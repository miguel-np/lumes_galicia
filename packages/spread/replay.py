"""Offline, single-weather-band wildfire hindcast. Never publishes a forecast."""
import argparse
from datetime import datetime
from importlib.metadata import version
import json
from pathlib import Path

import numpy as np
from pyretechnics.eulerian_level_set import SpreadState, spread_fire_with_phi_field
from pyretechnics.fuel_models import list_fuel_model_numbers
from pyretechnics.space_time_cube import SpaceTimeCube
import rasterio

# Import bounds for this experiment, in Pyretechnics units.
LIMITS = {
    "slope": 5, "aspect": 360, "fuel_model": 204, "canopy_cover": 1,
    "canopy_height": 100, "canopy_base_height": 100, "canopy_bulk_density": 2,
    "wind_speed_10m": 200, "upwind_direction": 360,
    "fuel_moisture_dead_1hr": 3, "fuel_moisture_dead_10hr": 3,
    "fuel_moisture_dead_100hr": 3, "fuel_moisture_live_herbaceous": 5,
    "fuel_moisture_live_woody": 5, "foliar_moisture": 5,
}


def read_grid(path, names, *, required_tags=("incident", "source", "at")):
    with rasterio.open(path, driver="GTiff") as src:
        t = src.transform
        if (src.crs != rasterio.crs.CRS.from_epsg(25829) or t.b or t.d
                or t.a != -t.e or not 5 <= t.a <= 100
                or min(src.shape) < 16 or max(src.shape) > 2048
                or src.descriptions != tuple(names)):
            raise ValueError("Invalid grid or band names")
        tags = src.tags()
        if not all(tags.get(k, "").strip() for k in required_tags):
            raise ValueError("Missing provenance")
        data = src.read(masked=True, out_dtype="float32")
        if np.ma.is_masked(data) or not np.isfinite(data.data).all():
            raise ValueError("Missing grid values")
        return t, tags, dict(zip(names, data.data, strict=True))


def timestamp(value):
    dt = datetime.fromisoformat(value)
    if dt.tzinfo is None:
        raise ValueError("Time zone required")
    return dt


def check_extent(mask):
    if not mask.any() or mask[[0, -1]].any() or mask[:, [0, -1]].any():
        raise ValueError("Empty or clipped fire footprint")


def footprint(values):
    if not np.isin(values, [0, 1]).all():
        raise ValueError("Expected binary burned area")
    mask = values == 1
    check_extent(mask)
    return mask


def validate_layers(layers):
    for name, upper in LIMITS.items():
        if layers[name].min() < 0 or layers[name].max() > upper:
            raise ValueError(f"Outside import range: {name}")
    if not np.isin(layers["fuel_model"], list_fuel_model_numbers()).all():
        raise ValueError("Unknown fuel model")
    if np.any(layers["canopy_base_height"] > layers["canopy_height"]):
        raise ValueError("Invalid canopy")


def simulate(layers, initial, metres, minutes):
    validate_layers(layers)
    # Raster rows increase southwards. The solver uses a lower-left origin.
    shape = (1, *initial.shape)
    cubes = {k: SpaceTimeCube(shape, np.flipud(v).copy()) for k, v in layers.items()}
    state = SpreadState(shape).set_resolution((minutes, metres, metres)).set_start_time(0)
    state.ignite_cells((0, 0), np.where(initial[::-1], -1, 1).astype("float32"))
    result = spread_fire_with_phi_field(cubes, state, max_duration=minutes)
    if result["stop_condition"] not in ("max duration reached", "no burnable cells"):
        raise ValueError("Incomplete simulation")
    matrices = result["spread_state"].get_full_matrices()
    phi = matrices["phi"][::-1]
    if not np.isfinite(phi).all():
        raise ValueError("Invalid solver output")
    predicted = phi < 0
    check_extent(predicted)
    return predicted


def scores(predicted, observed, metres):
    return {
        "iou": int((predicted & observed).sum()) / int((predicted | observed).sum()),
        "missed_ha": int((observed & ~predicted).sum()) * metres**2 / 10000,
        "excess_ha": int((predicted & ~observed).sum()) * metres**2 / 10000,
    }


def advance(initial, final, metres, minutes):
    def extremes(mask):
        rows, cols = np.nonzero(mask)
        return np.array([-rows.min(), cols.max(), rows.max(), -cols.min()])
    rates = (extremes(final) - extremes(initial)) * metres * 0.06 / minutes
    return dict(zip("NESW", rates.tolist(), strict=True))


def replay(inputs, observation):
    grid, start, layers = read_grid(inputs, [*LIMITS, "burned"])
    target_grid, end, truth = read_grid(observation, ["burned"])
    initial = footprint(layers.pop("burned"))
    observed = footprint(truth["burned"])
    if (grid != target_grid or initial.shape != observed.shape
            or start["incident"] != end["incident"] or (initial & ~observed).any()):
        raise ValueError("Incompatible incident, grid or cumulative footprint")
    at = timestamp(start["at"])
    minutes = (timestamp(end["at"]) - at).total_seconds() / 60
    if timestamp(start.get("available_by", "")) > at or not 1 <= minutes <= 60:
        raise ValueError("Invalid input cutoff or horizon")
    predicted = simulate(layers, initial, grid.a, minutes)
    return {
        "experimental": True, "pyretechnics": version("pyretechnics"),
        "incident": start["incident"], "at": start["at"], "minutes": minutes,
        "sources": [start["source"], end["source"]],
        **({"inputs_source": start["inputs_source"]} if "inputs_source" in start else {}),
        "model": scores(predicted, observed, grid.a),
        "persistence": scores(initial, observed, grid.a),
        "model_extent_kmh": advance(initial, predicted, grid.a, minutes),
        "observed_extent_kmh": advance(initial, observed, grid.a, minutes),
    }


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("inputs", type=Path)
    parser.add_argument("observation", type=Path)
    args = parser.parse_args()
    print(json.dumps(replay(args.inputs, args.observation), allow_nan=False, indent=2))

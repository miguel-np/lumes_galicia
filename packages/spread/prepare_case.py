"""Prepare the two replay GeoTIFFs from reviewed local inputs."""
import argparse
import json
from pathlib import Path
from tempfile import TemporaryDirectory

import rasterio
from rasterio.features import bounds, rasterize
from rasterio.transform import array_bounds
from rasterio.warp import transform_geom

from replay import LIMITS, footprint, read_grid, timestamp, validate_layers


def required_text(record, key):
    value = record[key]
    if not isinstance(value, str) or not value.strip():
        raise ValueError(f"Missing or invalid {key}")
    return value


def perimeter_mask(path, grid, shape):
    data = json.loads(path.read_text(encoding="utf-8"))
    if data["type"] != "FeatureCollection" or "crs" in data or not data["features"]:
        raise ValueError(f"Expected a nonempty WGS84 GeoJSON FeatureCollection: {path}")

    west, south, east, north = array_bounds(*shape, grid)
    geometries = []
    for feature in data["features"]:
        polygon = feature["geometry"]
        if not polygon or polygon["type"] not in ("Polygon", "MultiPolygon"):
            raise ValueError(f"Expected burned-area polygons: {path}")
        left, bottom, right, top = bounds(polygon)
        if not (-180 <= left <= right <= 180 and -90 <= bottom <= top <= 90):
            raise ValueError(f"Invalid WGS84 coordinates: {path}")
        projected = transform_geom("EPSG:4326", "EPSG:25829", polygon)
        left, bottom, right, top = bounds(projected)
        if not (west < left <= right < east and south < bottom <= top < north):
            raise ValueError(f"Perimeter extends outside the grid interior: {path}")
        geometries.append(projected)

    mask = rasterize(geometries, out_shape=shape, transform=grid, dtype="uint8",
                     all_touched=False, skip_invalid=False)
    return footprint(mask)


def write_grid(path, grid, bands, tags):
    first_band = next(iter(bands.values()))
    with rasterio.open(path, "w", driver="GTiff", width=first_band.shape[1],
                       height=first_band.shape[0], count=len(bands),
                       dtype=first_band.dtype, crs="EPSG:25829", transform=grid,
                       compress="deflate") as dst:
        dst.update_tags(**tags)
        for index, (name, values) in enumerate(bands.items(), 1):
            dst.set_band_description(index, name)
            dst.write(values.astype(first_band.dtype, copy=False), index)


def prepare_case(manifest, output):
    if output.exists():
        raise FileExistsError(f"Output directory already exists: {output}")
    case = json.loads(manifest.read_text(encoding="utf-8"))
    incident = required_text(case, "incident")
    start, end, inputs = (case[key] for key in ("start", "end", "inputs"))
    start_at = timestamp(required_text(start, "at"))
    end_at = timestamp(required_text(end, "at"))
    if not 60 <= (end_at - start_at).total_seconds() <= 3600:
        raise ValueError("Observation horizon must be from 1 to 60 minutes")

    start_available = timestamp(required_text(start, "available_by"))
    inputs_available = timestamp(required_text(inputs, "available_by"))
    available_by = max(start_available, inputs_available)
    if start_available < start_at or available_by > start_at:
        raise ValueError("Initial perimeter and input layers must be available at start")

    start_source = required_text(start, "source")
    end_source = required_text(end, "source")
    inputs_source = required_text(inputs, "source")
    if start_source == end_source:
        raise ValueError("Use distinct references for the two observed products")

    grid, _, layers = read_grid(manifest.parent / required_text(inputs, "file"),
                                LIMITS, required_tags=())
    validate_layers(layers)
    shape = layers["slope"].shape
    initial = perimeter_mask(manifest.parent / required_text(start, "file"), grid, shape)
    observed = perimeter_mask(manifest.parent / required_text(end, "file"), grid, shape)
    if (initial & ~observed).any():
        raise ValueError("Final perimeter does not contain the initial burned cells")

    with TemporaryDirectory(dir=output.parent) as temp:
        prepared = Path(temp) / "prepared"
        prepared.mkdir()
        write_grid(prepared / "inicio.tif", grid, {**layers, "burned": initial}, {
            "incident": incident, "at": start_at.isoformat(),
            "available_by": available_by.isoformat(), "source": start_source,
            "inputs_source": inputs_source,
        })
        write_grid(prepared / "observado.tif", grid, {"burned": observed.astype("uint8")}, {
            "incident": incident, "at": end_at.isoformat(), "source": end_source,
        })
        prepared.rename(output)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("manifest", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    try:
        prepare_case(args.manifest, args.output)
    except (OSError, KeyError, TypeError, ValueError, rasterio.errors.RasterioError) as error:
        parser.exit(1, f"{error}\n")

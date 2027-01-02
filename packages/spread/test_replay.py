import tempfile
import unittest
from pathlib import Path

import numpy as np
import rasterio
from rasterio.transform import from_origin

from replay import LIMITS, replay


class ReplayTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.inputs = Path(tmp.name) / "start.tif"
        self.observation = Path(tmp.name) / "end.tif"
        self.initial = np.zeros((161, 161), dtype="float32")
        self.initial[78:83, 78:83] = 1
        self.layers = dict(zip(LIMITS, [
            0, 0, 1, 0, 0, 0, 0, 12, 270, .05, .07, .09, .6, .9, 1
        ], strict=True))
        self.layers["burned"] = self.initial
        observed = self.initial.copy()
        observed[78:83, 83:93] = 1
        self.write(self.observation, {"burned": observed}, at="2025-08-01T10:10Z")

    def write(self, path, layers, at="2025-08-01T10:00Z", **tags):
        with rasterio.open(path, "w", driver="GTiff", width=161, height=161,
                           count=len(layers), dtype="float32", crs="EPSG:25829",
                           transform=from_origin(540000, 4700000, 20, 20)) as dst:
            dst.update_tags(incident="synthetic", source="fixture", at=at,
                            **{"available_by": at, **tags})
            for index, (key, value) in enumerate(layers.items(), 1):
                dst.set_band_description(index, key)
                dst.write(np.broadcast_to(value, self.initial.shape), index)

    def test_wind_and_metrics(self):
        self.write(self.inputs, self.layers)
        result = replay(self.inputs, self.observation)
        self.assertAlmostEqual(result["persistence"]["iou"], 1/3)
        self.assertEqual(result["persistence"]["missed_ha"], 2)
        self.assertAlmostEqual(result["observed_extent_kmh"]["E"], 1.2)
        rates = result["model_extent_kmh"]
        self.assertGreater(rates["E"], rates["W"])
        self.layers["upwind_direction"] = 180
        self.write(self.inputs, self.layers)
        rates = replay(self.inputs, self.observation)["model_extent_kmh"]
        self.assertGreater(rates["N"], rates["S"])

    def test_future_information(self):
        self.write(self.inputs, self.layers, available_by="2025-08-01T10:01Z")
        with self.assertRaisesRegex(ValueError, "cutoff"):
            replay(self.inputs, self.observation)

    def test_invalid_fuel_and_missing_weather(self):
        for key, value in [("fuel_model", 90), ("wind_speed_10m", np.nan)]:
            with self.subTest(key=key):
                self.write(self.inputs, {**self.layers, key: value})
                with self.assertRaises(ValueError):
                    replay(self.inputs, self.observation)

    def test_invalid_footprints(self):
        self.write(self.inputs, self.layers)
        for pos, value in [((0, 3), 1), ((80, 80), 0), ((90, 90), .5)]:
            bad = self.initial.copy()
            bad[pos] = value
            self.write(self.observation, {"burned": bad}, at="2025-08-01T10:10Z")
            with self.assertRaises(ValueError):
                replay(self.inputs, self.observation)

    def test_grid_and_incident(self):
        self.write(self.inputs, self.layers)
        with rasterio.open(self.observation, "r+") as dst:
            dst.update_tags(incident="different")
        with self.assertRaisesRegex(ValueError, "Incompatible"):
            replay(self.inputs, self.observation)
        with rasterio.open(self.observation, "r+") as dst:
            dst.update_tags(incident="synthetic")
            dst.transform = from_origin(540020, 4700000, 20, 20)
        with self.assertRaisesRegex(ValueError, "Incompatible"):
            replay(self.inputs, self.observation)

    def test_no_growth(self):
        self.write(self.inputs, {**self.layers, "fuel_model": 99})
        result = replay(self.inputs, self.observation)
        self.assertEqual(result["model"], result["persistence"])

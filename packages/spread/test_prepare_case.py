import json
from pathlib import Path
import tempfile
import unittest

import numpy as np
from rasterio.transform import from_origin
from rasterio.warp import transform_geom

from prepare_case import prepare_case, write_grid
from replay import LIMITS, replay


class PrepareCaseTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name)
        self.manifest = self.root / "case.json"
        self.output = self.root / "prepared"
        self.case = {
            "incident": "synthetic",
            "inputs": {"file": "layers.tif", "source": "synthetic stack v1",
                       "available_by": "2025-08-01T09:00Z"},
            "start": {"file": "start.geojson", "source": "synthetic observation A",
                      "at": "2025-08-01T10:00Z", "available_by": "2025-08-01T10:00Z"},
            "end": {"file": "end.geojson", "source": "synthetic observation B",
                    "at": "2025-08-01T10:10Z"},
        }
        values = [0, 0, 99, 0, 0, 0, 0, 12, 270, .05, .07, .09, .6, .9, 1]
        layers = {name: np.full((32, 32), value, dtype="float32")
                  for name, value in zip(LIMITS, values, strict=True)}
        write_grid(self.root / "layers.tif", from_origin(540000, 4700000, 20, 20),
                   layers, {})
        self.polygon("start.geojson", 540200, 540300)
        self.polygon("end.geojson", 540200, 540400)

    def polygon(self, file, west, east):
        south, north = 4699700, 4699800
        polygon = {"type": "Polygon", "coordinates": [[
            [west, south], [east, south], [east, north], [west, north], [west, south],
        ]]}
        geometry = transform_geom("EPSG:25829", "EPSG:4326", polygon)
        (self.root / file).write_text(json.dumps({
            "type": "FeatureCollection",
            "features": [{"type": "Feature", "geometry": geometry, "properties": {}}],
        }), encoding="utf-8")

    def prepare(self):
        self.manifest.write_text(json.dumps(self.case), encoding="utf-8")
        prepare_case(self.manifest, self.output)

    def test_prepared_files_run_through_replay(self):
        self.prepare()
        result = replay(self.output / "inicio.tif", self.output / "observado.tif")
        self.assertEqual(result["incident"], "synthetic")
        self.assertEqual(result["minutes"], 10)
        self.assertEqual(result["persistence"]["iou"], .5)
        self.assertEqual(result["persistence"]["missed_ha"], 1)
        self.assertEqual(result["inputs_source"], "synthetic stack v1")
        with self.assertRaises(FileExistsError):
            self.prepare()

    def test_late_inputs_and_perimeter_are_rejected(self):
        for key in ("inputs", "start"):
            with self.subTest(key=key):
                original = self.case[key]["available_by"]
                self.case[key]["available_by"] = "2025-08-01T10:01Z"
                with self.assertRaisesRegex(ValueError, "available at start"):
                    self.prepare()
                self.case[key]["available_by"] = original
        self.assertFalse(self.output.exists())

    def test_long_interval_is_rejected(self):
        self.case["end"]["at"] = "2025-08-01T11:01Z"
        with self.assertRaisesRegex(ValueError, "horizon"):
            self.prepare()
        self.assertFalse(self.output.exists())

    def test_clipped_geometry_is_rejected(self):
        self.polygon("end.geojson", 539999, 540400)
        with self.assertRaisesRegex(ValueError, "outside the grid"):
            self.prepare()
        self.assertFalse(self.output.exists())

    def test_inconsistent_accumulation_is_rejected(self):
        self.polygon("end.geojson", 540240, 540400)
        with self.assertRaisesRegex(ValueError, "does not contain"):
            self.prepare()
        self.assertFalse(self.output.exists())

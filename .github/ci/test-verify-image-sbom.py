"""Contract tests for the scanned image's SBOM (synthetic only)."""
import importlib.util
import pathlib
import unittest

path = pathlib.Path(__file__).with_name("verify-image-sbom.py")
spec = importlib.util.spec_from_file_location("verify_image_sbom", path)
module = importlib.util.module_from_spec(spec)
assert spec.loader is not None
spec.loader.exec_module(module)


IMAGE = "sha256:" + "a" * 64


def valid():
    return {
        "bomFormat": "CycloneDX",
        "specVersion": "1.6",
        "metadata": {
            "component": {
                "type": "container",
                "name": "lume-api:scan",
                "properties": [{"name": "aquasecurity:trivy:ImageID", "value": IMAGE}],
            }
        },
        "components": [{"type": "library", "name": "synthetic-package", "version": "1.0", "purl": "pkg:apk/alpine/synthetic-package@1.0"}],
    }


class VerifyImageSbom(unittest.TestCase):
    def test_inventory_matches_scanned_image(self):
        self.assertEqual(module.verify(valid(), IMAGE), 1)

    def test_wrong_image_rejected(self):
        with self.assertRaises(ValueError):
            module.verify(valid(), "sha256:" + "b" * 64)

    def test_empty_inventory_rejected(self):
        data = valid()
        data["components"] = []
        with self.assertRaises(ValueError):
            module.verify(data, IMAGE)

    def test_invalid_component_schema_rejected(self):
        data = valid()
        data["components"] = [{"type": "library", "version": "1.0"}]
        with self.assertRaises(ValueError):
            module.verify(data, IMAGE)

    def test_missing_image_identity_rejected(self):
        data = valid()
        data["metadata"]["component"]["properties"] = []
        with self.assertRaises(ValueError):
            module.verify(data, IMAGE)

    def test_wrong_document_format_rejected(self):
        data = valid()
        data["bomFormat"] = "not-a-sbom"
        with self.assertRaises(ValueError):
            module.verify(data, IMAGE)


if __name__ == "__main__":
    unittest.main()

"""Fail closed if a CycloneDX inventory is absent or not bound to the scanned image."""
import hashlib
import json
import pathlib
import re
import sys


def verify(document: object, expected_image_id: str) -> int:
    if re.fullmatch(r"sha256:[0-9a-f]{64}", expected_image_id) is None:
        raise ValueError("Invalid expected image identity")
    if not isinstance(document, dict) or document.get("bomFormat") != "CycloneDX":
        raise ValueError("Not a CycloneDX document")
    if document.get("specVersion") not in {"1.4", "1.5", "1.6", "1.7"}:
        raise ValueError("Unsupported CycloneDX specification version")
    metadata = document.get("metadata")
    component = metadata.get("component") if isinstance(metadata, dict) else None
    if not isinstance(component, dict) or component.get("type") != "container":
        raise ValueError("Missing container identity")
    properties = component.get("properties")
    if not isinstance(properties, list):
        raise ValueError("Missing scanner image properties")
    image_ids = [
        item.get("value") for item in properties
        if isinstance(item, dict) and item.get("name") == "aquasecurity:trivy:ImageID"
    ]
    if image_ids != [expected_image_id]:
        raise ValueError("SBOM does not identify the scanned runtime image")
    components = document.get("components")
    if not isinstance(components, list) or not components:
        raise ValueError("Empty or missing component inventory")
    versioned = 0
    for item in components:
        if not isinstance(item, dict) or not isinstance(item.get("name"), str) or not item["name"].strip():
            raise ValueError("Invalid component in inventory")
        if isinstance(item.get("version"), str) and item["version"].strip():
            versioned += 1
    if not versioned:
        raise ValueError("Inventory contains no versioned components")
    return len(components)


def main() -> int:
    if len(sys.argv) != 3:
        print("Usage: verify-image-sbom.py FILE IMAGE_ID", file=sys.stderr)
        return 2
    try:
        path = pathlib.Path(sys.argv[1])
        if path.stat().st_size > 50 * 1024 * 1024:
            raise ValueError("SBOM exceeds the bounded verification size")
        raw = path.read_bytes()
        count = verify(json.loads(raw), sys.argv[2])
    except (OSError, ValueError, UnicodeError) as error:
        print(f"SBOM verification failed: {type(error).__name__}", file=sys.stderr)
        return 1
    print(f"CycloneDX inventory: {count} components; SHA256 {hashlib.sha256(raw).hexdigest()}")
    return 0


if __name__ == "__main__":
    sys.exit(main())

#!/usr/bin/env python3
"""
Download the MobileNetV3-Small smoke/fire ONNX model from Hugging Face Hub.

This script downloads the quantized ONNX model, verifies its integrity with a test
inference, and saves it to the models/ directory.

Usage:
    python scripts/download_model.py
    python scripts/download_model.py --output ./models/custom_name.onnx
"""

import os
import sys
import argparse
import hashlib
import logging
from pathlib import Path

logging.basicConfig(level=logging.INFO, format="%(asctime)s [%(levelname)s] %(message)s")
logger = logging.getLogger(__name__)

REPO_ID: str = "lume-galicia/mobilenetv3-smoke-fire"
FILENAME: str = "mobilenetv3_smoke_fire_quantized.onnx"

EXPECTED_SHA256: str = ""  # Set after first upload; leave empty to skip checksum validation

MODELS_DIR: str = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "models")


def compute_sha256(filepath: str) -> str:
    sha = hashlib.sha256()
    with open(filepath, "rb") as f:
        for chunk in iter(lambda: f.read(8192), b""):
            sha.update(chunk)
    return sha.hexdigest()


def download_model(output_path: str) -> bool:
    try:
        from huggingface_hub import hf_hub_download
    except ImportError:
        logger.error(
            "huggingface_hub is not installed. Run: pip install huggingface_hub"
        )
        return False

    logger.info("Downloading model from %s/%s ...", REPO_ID, FILENAME)

    try:
        downloaded_path = hf_hub_download(
            repo_id=REPO_ID,
            filename=FILENAME,
            cache_dir=os.path.join(MODELS_DIR, ".cache"),
            local_dir_use_symlinks=False,
        )
    except Exception as e:
        logger.error("Download failed. The model may not be public yet.")
        logger.error(
            "If you have the .onnx file locally, place it at: %s", output_path
        )
        logger.error("Original error: %s", e)
        return False

    if EXPECTED_SHA256:
        actual_sha = compute_sha256(downloaded_path)
        if actual_sha != EXPECTED_SHA256:
            logger.error(
                "Checksum mismatch!\n  Expected: %s\n  Got:      %s",
                EXPECTED_SHA256,
                actual_sha,
            )
            return False
        logger.info("Checksum verified: %s", actual_sha[:16])

    os.makedirs(os.path.dirname(output_path), exist_ok=True)

    if os.path.abspath(downloaded_path) != os.path.abspath(output_path):
        import shutil
        shutil.copy2(downloaded_path, output_path)
        logger.info("Model copied to: %s", output_path)
    else:
        logger.info("Model already at: %s", output_path)

    return True


def verify_model(model_path: str) -> bool:
    try:
        import numpy as np
        import onnxruntime as ort
    except ImportError as e:
        logger.warning("Cannot verify model (missing dependency): %s", e)
        return True

    if not os.path.exists(model_path):
        logger.error("Model file not found at: %s", model_path)
        return False

    logger.info("Running verification inference...")

    try:
        session = ort.InferenceSession(model_path, providers=["CPUExecutionProvider"])
    except Exception as e:
        logger.error("Failed to load ONNX model: %s", e)
        return False

    input_name = session.get_inputs()[0].name
    input_shape = session.get_inputs()[0].shape

    batch_size = input_shape[0] if input_shape[0] > 0 else 1
    channels = input_shape[1]
    height = input_shape[2] if len(input_shape) > 2 else 224
    width = input_shape[3] if len(input_shape) > 3 else 224

    dummy_input = np.random.randn(batch_size, channels, height, width).astype(np.float32)
    output = session.run(None, {input_name: dummy_input})

    logger.info(
        "Verification passed. Input shape=%s, Output shape=%s",
        (batch_size, channels, height, width),
        output[0].shape,
    )

    return True


def main() -> None:
    parser = argparse.ArgumentParser(
        description="Download MobileNetV3 smoke/fire ONNX model from Hugging Face"
    )
    parser.add_argument(
        "--output",
        default=os.path.join(MODELS_DIR, FILENAME),
        help="Output path for the downloaded model (default: models/mobilenetv3_smoke_fire_quantized.onnx)",
    )
    parser.add_argument(
        "--skip-verify",
        action="store_true",
        help="Skip verification inference after download",
    )
    args = parser.parse_args()

    os.makedirs(MODELS_DIR, exist_ok=True)

    if os.path.exists(args.output) and not EXPECTED_SHA256:
        logger.info("Model already exists at %s, skipping download.", args.output)
    else:
        success = download_model(args.output)
        if not success:
            logger.warning(
                "Download failed. Place the model file manually at: %s", args.output
            )
            logger.warning(
                "Expected model: %s from Hugging Face repo %s", FILENAME, REPO_ID
            )
            sys.exit(1)

    if not args.skip_verify:
        if not verify_model(args.output):
            logger.error("Model verification failed.")
            sys.exit(1)

    logger.info("Model ready at: %s", args.output)


if __name__ == "__main__":
    main()

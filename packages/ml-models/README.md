# ML Models Service - Lume Galicia

Machine learning inference service for smoke and fire detection in citizen-submitted images.

## Architecture Overview

```
┌─────────────┐     ┌──────────────┐     ┌────────────────┐
│  API Client  │────▶│  FastAPI App  │────▶│  ONNX Runtime   │
│  (PHP/Node)  │     │  :8000        │     │  + MobileNetV3  │
└─────────────┘     └──────────────┘     └────────────────┘
```

The service wraps a quantized MobileNetV3-Small model fine-tuned for smoke/fire classification, served via ONNX Runtime for efficient CPU inference.

## Models Used

### MobileNetV3-Small (Quantized)

- **Architecture:** MobileNetV3-Small with 0.5x width multiplier, INT8 quantized
- **Input:** 224×224 RGB images
- **Classes:** `no_fire`, `smoke`, `fire`
- **Size:** ~2.5 MB (quantized ONNX)
- **Inference time:** ~30-50ms on CPU

The model is fine-tuned on a curated dataset of wildfire, smoke plume, and control images from:
- Flickr Wildfire Dataset
- NOAA satellite imagery
- FireSmoke dataset
- Custom labeled Galicia region images

## Download Model Weights

The ONNX model is hosted on Hugging Face Hub. Run the download script before first use:

```bash
python scripts/download_model.py
```

This downloads the model to `./models/mobilenetv3_smoke_fire_quantized.onnx` and runs a verification inference.

## Runtime verification

The runtime uses OpenCV headless rather than Pillow after the unpatched GHSA-rr9w-vmjp-9cg9 advisory. Decoding only permits JPEG, PNG and WebP with hard byte and pixel limits; RGB normalization and synthetic input shapes are tested with `python -m unittest discover -s tests -v`. This does not certify numerical equivalence or wildfire-model accuracy without the real, checksum-verified model. The service fails closed when the model is absent. Optional model-preparation tools require a separate installation and are not present in the inference runtime.

## Run Locally

### Prerequisites

- Python 3.14
- pip

### Setup

```bash
# Create virtual environment
python -m venv .venv
source .venv/bin/activate

# Install dependencies
pip install --require-hashes -r requirements.txt

# Download model
python scripts/download_model.py

# Run server
uvicorn app.main:app --host 0.0.0.0 --port 8000 --reload
```

### Environment Variables

Copy `.env.example` to `.env` and adjust as needed:

| Variable | Default | Description |
|---|---|---|
| `MODEL_PATH` | `./models/mobilenetv3_smoke_fire_quantized.onnx` | Path to ONNX model file |
| `LOG_LEVEL` | `INFO` | Python logging level |
| `CONFIDENCE_THRESHOLD` | `0.6` | Minimum confidence for positive classification |
| `MAX_IMAGE_SIZE_MB` | `10` | Maximum accepted image payload size |
| `PORT` | `8000` | Server port |

## Docker

```bash
# Build image
docker build -t lume-galicia/ml-models:latest .

# Run container
docker run -p 8000:8000 \
  -e MODEL_PATH=/app/models/mobilenetv3_smoke_fire_quantized.onnx \
  lume-galicia/ml-models:latest
```

## API Endpoints

### `GET /health`

Returns service health status.

```json
{
  "model_loaded": true,
  "onnx_version": "1.18.0",
  "memory_usage_mb": 45.2
}
```

### `POST /predict`

General image classification endpoint.

**Request:**
```json
{
  "image": "<base64_encoded_image>",
  "return_top3": false
}
```

**Response:**
```json
{
  "prediction": "smoke",
  "confidence": 0.87,
  "top3": [
    {"class": "smoke", "probability": 0.87},
    {"class": "fire", "probability": 0.09},
    {"class": "no_fire", "probability": 0.04}
  ],
  "inference_time_ms": 42.3
}
```

### `POST /classify-smoke`

Specialized smoke detection with tuned thresholds.

**Request:**
```json
{
  "image": "<base64_encoded_image>"
}
```

**Response:**
```json
{
  "smoke_detected": true,
  "confidence": 0.87,
  "recommendation": "likely_smoke",
  "inference_time_ms": 41.1
}
```

## Error Responses

All endpoints return standard error format:

```json
{
  "error": {
    "code": "IMAGE_TOO_LARGE",
    "message": "Image exceeds maximum size of 10MB"
  }
}
```

Common error codes: `IMAGE_TOO_LARGE`, `INVALID_IMAGE`, `MODEL_NOT_LOADED`, `INFERENCE_ERROR`, `DECODE_ERROR`.

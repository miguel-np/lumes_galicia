import os
import sys
import time
import logging
from contextlib import asynccontextmanager
from typing import Optional

from fastapi import FastAPI, HTTPException, status, Request
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse
import numpy as np

from .image import decode_image, InvalidImage, ImageTooLarge

from .model import create_model, MlModel
from .schemas import (
    PredictRequest,
    PredictResponse,
    SmokeClassifyRequest,
    SmokeClassifyResponse,
    HealthResponse,
    ErrorResponse,
)

LOG_LEVEL: str = os.environ.get("LOG_LEVEL", "INFO").upper()
logging.basicConfig(
    level=getattr(logging, LOG_LEVEL, logging.INFO),
    format="%(asctime)s [%(levelname)s] %(name)s: %(message)s",
    datefmt="%Y-%m-%dT%H:%M:%S",
    stream=sys.stdout,
)
logger = logging.getLogger("ml_models")

ml_model: Optional[MlModel] = None


@asynccontextmanager
async def lifespan(app: FastAPI):
    global ml_model
    logger.info("Starting ML Models service...")
    try:
        ml_model = create_model()
        ml_model.load()
        logger.info("Model loaded successfully")
    except Exception as e:
        logger.error("Failed to load model: %s", e)
        ml_model = create_model()
    yield
    logger.info("Shutting down ML Models service")


app = FastAPI(
    title="Lume Galicia - ML Models",
    description="Machine learning inference service for smoke and fire detection in citizen-submitted images",
    version="0.1.0",
    lifespan=lifespan,
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=[
        "http://localhost:3000",
        "http://localhost:8000",
        "http://localhost:8080",
    ],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)


@app.middleware("http")
async def log_requests(request: Request, call_next):
    t0 = time.perf_counter()
    response = await call_next(request)
    elapsed_ms = (time.perf_counter() - t0) * 1000
    logger.info(
        "%s %s -> %d (%.2fms)",
        request.method,
        request.url.path,
        response.status_code,
        elapsed_ms,
    )
    return response


def _decode_image(b64_string: str) -> np.ndarray:
    try:
        return decode_image(b64_string)
    except ImageTooLarge as exc:
        raise HTTPException(
            status_code=status.HTTP_413_REQUEST_ENTITY_TOO_LARGE,
            detail={"error": {"code": "IMAGE_TOO_LARGE", "message": str(exc)}},
        ) from exc
    except InvalidImage as exc:
        raise HTTPException(
            status_code=status.HTTP_400_BAD_REQUEST,
            detail={"error": {"code": "INVALID_IMAGE", "message": str(exc)}},
        ) from exc


@app.get("/health", response_model=HealthResponse)
async def health_check():
    if ml_model is None or not ml_model.is_loaded():
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail={"error": {"code": "MODEL_NOT_LOADED", "message": "Model is not loaded"}},
        )

    import onnxruntime

    return HealthResponse(
        model_loaded=True,
        onnx_version=onnxruntime.__version__,
        memory_usage_mb=ml_model.get_memory_usage_mb(),
    )


@app.post("/predict", response_model=PredictResponse)
async def predict(request: PredictRequest):
    if ml_model is None or not ml_model.is_loaded():
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail={"error": {"code": "MODEL_NOT_LOADED", "message": "Model is not loaded"}},
        )

    image = _decode_image(request.image)

    try:
        predicted_class, confidence, top3, inference_time_ms = ml_model.predict(image)
    except Exception as e:
        logger.exception("Inference failed")
        raise HTTPException(
            status_code=status.HTTP_500_INTERNAL_SERVER_ERROR,
            detail={
                "error": {
                    "code": "INFERENCE_ERROR",
                    "message": "Inference failed",
                }
            },
        )

    response = PredictResponse(
        prediction=predicted_class,
        confidence=round(confidence, 4),
        inference_time_ms=round(inference_time_ms, 2),
    )

    if request.return_top3:
        response.top3 = [{"class": cls, "probability": round(prob, 4)} for cls, prob in top3]

    return response


@app.post("/classify-smoke", response_model=SmokeClassifyResponse)
async def classify_smoke(request: SmokeClassifyRequest):
    if ml_model is None or not ml_model.is_loaded():
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail={"error": {"code": "MODEL_NOT_LOADED", "message": "Model is not loaded"}},
        )

    image = _decode_image(request.image)

    try:
        predicted_class, confidence, _top3, inference_time_ms = ml_model.predict(image)
    except Exception as e:
        logger.exception("Smoke classification failed")
        raise HTTPException(
            status_code=status.HTTP_500_INTERNAL_SERVER_ERROR,
            detail={
                "error": {
                    "code": "INFERENCE_ERROR",
                    "message": "Inference failed",
                }
            },
        )

    smoke_detected = predicted_class in ("smoke", "fire")

    if smoke_detected and confidence >= 0.85:
        recommendation = "high_confidence_smoke"
    elif smoke_detected and confidence >= ml_model.confidence_threshold:
        recommendation = "likely_smoke"
    elif not smoke_detected and confidence >= ml_model.confidence_threshold:
        recommendation = "clear"
    else:
        recommendation = "uncertain"

    return SmokeClassifyResponse(
        smoke_detected=smoke_detected,
        confidence=round(confidence, 4),
        recommendation=recommendation,
        inference_time_ms=round(inference_time_ms, 2),
    )


@app.exception_handler(Exception)
async def global_exception_handler(request: Request, exc: Exception):
    if isinstance(exc, HTTPException):
        return JSONResponse(
            status_code=exc.status_code,
            content=exc.detail if isinstance(exc.detail, dict) else {"error": {"code": "UNKNOWN", "message": str(exc.detail)}},
        )
    logger.exception("Unhandled exception: %s", exc)
    return JSONResponse(
        status_code=status.HTTP_500_INTERNAL_SERVER_ERROR,
        content={"error": {"code": "INTERNAL_ERROR", "message": "An unexpected error occurred"}},
    )

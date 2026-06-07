from pydantic import BaseModel, Field, field_validator
from typing import Optional
import base64
import binascii


class PredictRequest(BaseModel):
    image: str = Field(..., description="Base64-encoded image string (without data URI prefix)")
    return_top3: bool = Field(default=False, description="Whether to return top-3 class probabilities")

    @field_validator("image")
    @classmethod
    def validate_base64(cls, v: str) -> str:
        v = v.strip()
        if "," in v and v.startswith("data:"):
            v = v.split(",", 1)[1]
        try:
            base64.b64decode(v, validate=True)
        except (binascii.Error, ValueError) as e:
            raise ValueError(f"Invalid base64 image data: {e}")
        return v


class PredictResponse(BaseModel):
    prediction: str = Field(..., description="Predicted class label")
    confidence: float = Field(..., ge=0.0, le=1.0, description="Confidence score for the prediction")
    top3: Optional[list[dict[str, float]]] = Field(None, description="Top-3 class probabilities")
    inference_time_ms: float = Field(..., description="Inference time in milliseconds")


class SmokeClassifyRequest(BaseModel):
    image: str = Field(..., description="Base64-encoded image string")

    @field_validator("image")
    @classmethod
    def validate_base64(cls, v: str) -> str:
        v = v.strip()
        if "," in v and v.startswith("data:"):
            v = v.split(",", 1)[1]
        try:
            base64.b64decode(v, validate=True)
        except (binascii.Error, ValueError) as e:
            raise ValueError(f"Invalid base64 image data: {e}")
        return v


class SmokeClassifyResponse(BaseModel):
    smoke_detected: bool = Field(..., description="Whether smoke was detected")
    confidence: float = Field(..., ge=0.0, le=1.0, description="Confidence score")
    recommendation: str = Field(..., description="Suggested action based on confidence")
    inference_time_ms: float = Field(..., description="Inference time in milliseconds")


class HealthResponse(BaseModel):
    model_loaded: bool = Field(..., description="Whether the ONNX model is loaded")
    onnx_version: str = Field(..., description="ONNX Runtime version string")
    memory_usage_mb: float = Field(..., description="Approximate memory usage in MB")


class ErrorResponse(BaseModel):
    error: dict[str, str] = Field(..., description="Error code and message")

import os
import time
import logging
from pathlib import Path
from typing import Optional

import numpy as np
import onnxruntime as ort
from PIL import Image

logger = logging.getLogger(__name__)

CLASS_LABELS: list[str] = ["no_fire", "smoke", "fire"]

INPUT_SIZE: int = 224

MEAN: np.ndarray = np.array([0.485, 0.456, 0.406], dtype=np.float32)
STD: np.ndarray = np.array([0.229, 0.224, 0.225], dtype=np.float32)


class MlModel:

    def __init__(self, model_path: str, confidence_threshold: float = 0.6):
        self.model_path = model_path
        self.confidence_threshold = confidence_threshold
        self.session: Optional[ort.InferenceSession] = None
        self._input_name: str = ""
        self._output_name: str = ""

    def load(self) -> None:
        if not os.path.exists(self.model_path):
            raise FileNotFoundError(f"Model file not found at: {self.model_path}")

        providers = ["CPUExecutionProvider"]

        try:
            self.session = ort.InferenceSession(self.model_path, providers=providers)
        except Exception as e:
            logger.warning("Failed to create session with CPUExecutionProvider, trying defaults: %s", e)
            self.session = ort.InferenceSession(self.model_path, providers=ort.get_available_providers())

        self._input_name = self.session.get_inputs()[0].name
        self._output_name = self.session.get_outputs()[0].name

        input_shape = self.session.get_inputs()[0].shape
        output_info = self.session.get_outputs()[0]

        logger.info(
            "Model loaded. Path=%s, Input=%s shape=%s, Output=%s type=%s, Providers=%s",
            self.model_path,
            self._input_name,
            input_shape,
            self._output_name,
            output_info.type,
            self.session.get_providers(),
        )

    def _preprocess(self, image: Image.Image) -> np.ndarray:
        if image.mode != "RGB":
            image = image.convert("RGB")

        image = image.resize((INPUT_SIZE, INPUT_SIZE), Image.BICUBIC)

        img_array = np.array(image, dtype=np.float32) / 255.0
        img_array = (img_array - MEAN) / STD
        img_array = np.transpose(img_array, (2, 0, 1))
        img_array = np.expand_dims(img_array, axis=0)
        return img_array.astype(np.float32)

    def _softmax(self, x: np.ndarray) -> np.ndarray:
        x_max = np.max(x, axis=-1, keepdims=True)
        e_x = np.exp(x - x_max)
        return e_x / np.sum(e_x, axis=-1, keepdims=True)

    def predict(self, image: Image.Image) -> tuple[str, float, list[tuple[str, float]], float]:
        if self.session is None:
            raise RuntimeError("Model not loaded. Call load() first.")

        t0 = time.perf_counter()
        input_tensor = self._preprocess(image)
        preprocess_ms = (time.perf_counter() - t0) * 1000

        t1 = time.perf_counter()
        outputs = self.session.run([self._output_name], {self._input_name: input_tensor})
        inference_ms = (time.perf_counter() - t1) * 1000

        logits = outputs[0]
        probabilities = self._softmax(logits)[0]

        top_indices = np.argsort(probabilities)[::-1]
        top3: list[tuple[str, float]] = [
            (CLASS_LABELS[idx], float(probabilities[idx])) for idx in top_indices[:3]
        ]

        predicted_class = CLASS_LABELS[top_indices[0]]
        confidence = float(probabilities[top_indices[0]])

        total_ms = preprocess_ms + inference_ms
        logger.debug(
            "Predict: %s (%.4f) | top3=%s | pre=%.2fms inf=%.2fms",
            predicted_class, confidence, top3, preprocess_ms, inference_ms,
        )

        return predicted_class, confidence, top3, total_ms

    def is_loaded(self) -> bool:
        return self.session is not None

    def get_memory_usage_mb(self) -> float:
        model_size = os.path.getsize(self.model_path) if os.path.exists(self.model_path) else 0
        overhead_factor = 3.5
        return round((model_size / (1024 * 1024)) * overhead_factor, 2)


def create_model() -> MlModel:
    model_path = os.environ.get("MODEL_PATH", "./models/mobilenetv3_smoke_fire_quantized.onnx")
    confidence_threshold = float(os.environ.get("CONFIDENCE_THRESHOLD", "0.6"))
    return MlModel(model_path=model_path, confidence_threshold=confidence_threshold)

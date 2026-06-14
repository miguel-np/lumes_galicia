# ML Models

Este directorio contiene los modelos ONNX para detección local de incendios.

## Modelo actual
- `mobilenetv3_smoke_fire_quantized.onnx` — MobileNetV3 cuantizado entrenado para detección de humo/fuego

## Descarga
```bash
python download_model.py
```

## Nota para MVP
El fallback local del backend (`ImageScoringService::runLocalModel()`) usa análisis de histograma de color basado en PHP GD mientras el modelo ONNX no esté disponible.

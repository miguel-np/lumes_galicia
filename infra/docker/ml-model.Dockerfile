FROM python:3.14-slim

ENV PYTHONUNBUFFERED=1
ENV PYTHONDONTWRITEBYTECODE=1
ENV PIP_NO_CACHE_DIR=1
ENV PIP_DISABLE_PIP_VERSION_CHECK=1

RUN apt-get update && apt-get install -y --no-install-recommends \
    libgl1-mesa-glx \
    libglib2.0-0 \
    libsm6 \
    libxext6 \
    libxrender1 \
    libgomp1 \
    && rm -rf /var/lib/apt/lists/*

RUN pip install --no-cache-dir \
    torch==2.3.0 \
    onnxruntime==1.18.0 \
    fastapi==0.111.0 \
    uvicorn[standard]==0.29.0 \
    pillow==10.3.0 \
    numpy==1.26.4

WORKDIR /app

COPY ml/requirements.txt ml/ /app/ml/
RUN pip install --no-cache-dir -r ml/requirements.txt 2>/dev/null || true

COPY ml/src/ /app/src/
COPY ml/models/ /app/models/

RUN mkdir -p /app/models && chmod -R 755 /app

RUN addgroup --system appuser && adduser --system --no-create-home --ingroup appuser appuser
RUN chown -R appuser:appuser /app

USER appuser

EXPOSE 8001

HEALTHCHECK --interval=20s --timeout=5s --start-period=45s --retries=3 \
    CMD python -c "import urllib.request; urllib.request.urlopen('http://localhost:8001/health')" || exit 1

CMD ["uvicorn", "src.main:app", "--host", "0.0.0.0", "--port", "8001", "--workers", "1", "--log-level", "info"]

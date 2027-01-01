# Local inference runtime. A real, verified model is deliberately not included.
# Public Wolfi base pinned by digest. Install the explicitly selected Python
# minor/patch from Wolfi rather than trusting a floating image's interpreter.
FROM cgr.dev/chainguard/wolfi-base:latest@sha256:74d536b01031e1db25591bbad60e580f3cd971931b0137514156327da6b1ab3b AS base
RUN apk upgrade --no-cache \
    && apk add --no-cache python-3.14=3.14.11_git20261230-r0 libgcc libstdc++ zlib ca-certificates

FROM base AS build
RUN apk add --no-cache uv=0.14.0-r2
WORKDIR /app
ENV PYTHONUNBUFFERED=1 PYTHONDONTWRITEBYTECODE=1 UV_PYTHON_DOWNLOADS=never
COPY packages/ml-models/requirements.txt ./
RUN python3.14 -c 'import sys; assert sys.version_info[:3] == (3, 14, 11)' \
    && uv venv --python /usr/bin/python3.14 /venv \
    && uv pip sync --python /venv/bin/python --require-hashes requirements.txt \
    && uv pip check --python /venv/bin/python
COPY packages/ml-models/app ./app
COPY packages/ml-models/tests ./tests
RUN --network=none /venv/bin/python -m unittest discover -s tests -v

FROM base
ENV PYTHONUNBUFFERED=1 PYTHONDONTWRITEBYTECODE=1
WORKDIR /app
COPY --from=build /venv /venv
COPY --from=build /app/app ./app
# Import under the actual scanner image; missing runtime shared libraries fail closed.
USER 65532
RUN --network=none ["/venv/bin/python", "-c", "import cv2, onnxruntime; import app.main"]
EXPOSE 8000
ENTRYPOINT ["/venv/bin/python", "-m", "uvicorn"]
CMD ["app.main:app", "--host", "0.0.0.0", "--port", "8000"]

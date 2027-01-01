# Local inference runtime. A real, verified model is deliberately not included.
# Free public Chainguard starter images, matched Python 3.14 builds pinned by digest.
FROM cgr.dev/chainguard/python:latest-dev@sha256:0344b27fa451a984894f042681f5413303fa942784a522b803306fc485a4f769 AS build
USER root
WORKDIR /app
ENV PYTHONUNBUFFERED=1 PYTHONDONTWRITEBYTECODE=1
COPY requirements.txt ./
RUN python -c 'import sys; assert sys.version_info[:2] == (3, 14)' \
    && python -m venv --without-pip /venv \
    && uv pip sync --python /venv/bin/python --require-hashes requirements.txt \
    && uv pip check --python /venv/bin/python
COPY app ./app
COPY tests ./tests
RUN --network=none /venv/bin/python -m unittest discover -s tests -v

FROM cgr.dev/chainguard/python:latest@sha256:174707db8b69d8d79493270fadcff3f3b9b687ea59c8915e80f3cfc30cff71d3
ENV PYTHONUNBUFFERED=1 PYTHONDONTWRITEBYTECODE=1
WORKDIR /app
COPY --from=build /venv /venv
COPY --from=build /app/app ./app
# Import under the actual scanner image; missing runtime shared libraries fail closed.
RUN --network=none ["/venv/bin/python", "-c", "import cv2, onnxruntime; import app.main"]
USER 65532
EXPOSE 8000
ENTRYPOINT ["/venv/bin/python", "-m", "uvicorn"]
CMD ["app.main:app", "--host", "0.0.0.0", "--port", "8000"]

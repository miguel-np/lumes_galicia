"""Bounded local image decoding for inference; never accepts a remote URL."""
import base64
import binascii
import os

# OpenCV checks image dimensions before decoder allocation. Keep a hard pixel cap
# independent of the encoded byte limit (including for highly compressed files).
MAX_IMAGE_PIXELS = 25_000_000
os.environ['OPENCV_IO_MAX_IMAGE_PIXELS'] = str(MAX_IMAGE_PIXELS)

import cv2
import numpy as np

MAX_IMAGE_SIZE_BYTES = min(10 * 1024 * 1024, int(os.environ.get('MAX_IMAGE_SIZE_MB', '10')) * 1024 * 1024)
if MAX_IMAGE_SIZE_BYTES < 1:
    raise ValueError('MAX_IMAGE_SIZE_MB must be positive')
MAX_ENCODED_SIZE = ((MAX_IMAGE_SIZE_BYTES + 2) // 3) * 4


class InvalidImage(ValueError):
    pass


class ImageTooLarge(InvalidImage):
    pass


def normalize_base64(value: str) -> str:
    value = value.strip()
    if value.startswith('data:'):
        prefix, separator, value = value.partition(',')
        if not separator or prefix not in ('data:image/jpeg;base64', 'data:image/png;base64', 'data:image/webp;base64'):
            raise InvalidImage('Unsupported image data URI')
    if len(value) > MAX_ENCODED_SIZE:
        raise ImageTooLarge('Image exceeds maximum encoded size')
    if not value:
        raise InvalidImage('Image cannot be empty')
    return value


def decode_image(value: str) -> np.ndarray:
    """Return a three-channel uint8 RGB image from supported image bytes."""
    value = normalize_base64(value)
    try:
        raw = base64.b64decode(value, validate=True)
    except (binascii.Error, ValueError) as exc:
        raise InvalidImage('Invalid base64 image data') from exc
    if len(raw) > MAX_IMAGE_SIZE_BYTES:
        raise ImageTooLarge('Image exceeds maximum decoded byte size')
    valid_signature = (raw.startswith(b'\xff\xd8\xff') or raw.startswith(b'\x89PNG\r\n\x1a\n')
                       or (raw.startswith(b'RIFF') and raw[8:12] == b'WEBP'))
    if not valid_signature:
        raise InvalidImage('Unsupported image format')
    try:
        bgr = cv2.imdecode(np.frombuffer(raw, dtype=np.uint8), cv2.IMREAD_COLOR | cv2.IMREAD_IGNORE_ORIENTATION)
    except cv2.error as exc:
        raise InvalidImage('Could not decode image within safety limits') from exc
    if bgr is None or bgr.ndim != 3 or bgr.shape[2] != 3:
        raise InvalidImage('Could not decode image')
    if bgr.shape[0] * bgr.shape[1] > MAX_IMAGE_PIXELS:
        raise ImageTooLarge('Image exceeds maximum pixel count')
    return cv2.cvtColor(bgr, cv2.COLOR_BGR2RGB)


def resize_rgb(image: np.ndarray, size: int) -> np.ndarray:
    if image.ndim != 3 or image.shape[2] != 3 or image.dtype != np.uint8 or not image.size:
        raise InvalidImage('Expected a non-empty uint8 RGB image')
    return cv2.resize(image, (size, size), interpolation=cv2.INTER_CUBIC)

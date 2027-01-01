import asyncio
import base64
import unittest
from unittest.mock import patch

import cv2
import numpy as np
from fastapi import HTTPException

from app import image
from app.main import health_check
from app.model import MlModel, MEAN, STD
from app.schemas import PredictRequest, PredictResponse


class ImagePipelineTest(unittest.TestCase):
    def fixture(self):
        bgr = np.zeros((12, 16, 3), dtype=np.uint8)
        bgr[:, :, 2] = 255
        success, encoded = cv2.imencode('.png', bgr)
        self.assertTrue(success)
        return base64.b64encode(encoded.tobytes()).decode()

    def test_decodes_rgb_and_preserves_channel_order(self):
        result = image.decode_image(self.fixture())
        self.assertEqual((12, 16, 3), result.shape)
        self.assertEqual(np.uint8, result.dtype)
        np.testing.assert_array_equal(result[0, 0], [255, 0, 0])

    def test_rejects_malformed_and_nonimage_base64(self):
        for value in ('not@base64', base64.b64encode(b'not an image').decode(), ''):
            with self.subTest(value=value), self.assertRaises(image.InvalidImage):
                image.decode_image(value)

    def test_limits_encoded_length_before_decoding(self):
        with patch.object(image, 'MAX_ENCODED_SIZE', 4):
            with self.assertRaises(image.ImageTooLarge):
                image.decode_image(self.fixture())

    def test_limits_pixel_count(self):
        with patch.object(image, 'MAX_IMAGE_PIXELS', 1):
            with self.assertRaises(image.ImageTooLarge):
                image.decode_image(self.fixture())

    def test_preprocess_preserves_shape_and_rgb_normalization(self):
        model = MlModel('synthetic-missing-model.onnx')
        tensor = model._preprocess(image.decode_image(self.fixture()))
        self.assertEqual((1, 3, 224, 224), tensor.shape)
        self.assertEqual(np.float32, tensor.dtype)
        np.testing.assert_allclose(tensor[0, :, 100, 100], ([1.0, 0.0, 0.0] - MEAN) / STD, atol=1e-6)

    def test_missing_model_never_claims_healthy(self):
        with self.assertRaises(HTTPException) as ctx:
            asyncio.run(health_check())
        self.assertEqual(503, ctx.exception.status_code)

    def test_schema_accepts_top3_class_strings(self):
        request = PredictRequest(image=self.fixture(), return_top3=True)
        self.assertTrue(request.return_top3)
        response = PredictResponse(prediction='smoke', confidence=.5, inference_time_ms=1,
                                   top3=[{'class': 'smoke', 'probability': .5}])
        self.assertEqual('smoke', response.top3[0]['class'])


if __name__ == '__main__':
    unittest.main()

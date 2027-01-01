import importlib.util
import json
import pathlib
import secrets
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location("check", pathlib.Path(__file__).with_name("check-secret-scan.py"))
check = importlib.util.module_from_spec(spec)
spec.loader.exec_module(check)


class SecretScanTest(unittest.TestCase):
    def setUp(self):
        self.approved, self.values = check.fixture_values(
            '<env name="JWT_PASSPHRASE" value="' + "a" * 64 + '"/>',
            "DATABASE_URL: " + "postgresql://lume:" + secrets.token_hex(16) + "@postgres:5432/fixture",
            "DATABASE_URL: " + "postgresql://lume:" + secrets.token_hex(16) + "@postgres:5432/test",
        )
        self.records = []
        for (detector, commit, path, line), raw in self.approved.items():
            self.records.append({
                "DetectorName": detector, "DecoderName": "PLAIN", "Verified": False,
                "Raw": raw, "SourceMetadata": {"Data": {"Git": {"commit": commit, "file": path, "line": line}}},
            })

    def evaluate(self, records, status=183):
        return check.evaluate([json.dumps(item) for item in records], status, self.approved)[0]

    def test_exact_records_only(self):
        self.assertEqual(3, len(self.records))
        self.assertTrue(self.evaluate(self.records))
        self.assertTrue(self.evaluate([], 0))
        self.assertFalse(self.evaluate(self.records, 0))
        self.assertFalse(self.evaluate([], 183))
        self.assertFalse(self.evaluate(self.records, 1))
        self.assertFalse(self.evaluate(self.records, 125))

    def test_reject_different_value_detector_commit_file_line_and_verified(self):
        for field, value in [("Raw", "new"), ("RawV2", "new"), ("DetectorName", "Other"), ("DecoderName", "UNKNOWN"), ("Verified", True)]:
            with self.subTest(field=field):
                record = self.records[0] | {field: value}
                self.assertFalse(self.evaluate(self.records + [record]))
        for field, value in [("commit", "new"), ("file", "other"), ("line", 63)]:
            with self.subTest(field=field):
                record = json.loads(json.dumps(self.records[0]))
                record["SourceMetadata"]["Data"]["Git"][field] = value
                self.assertFalse(self.evaluate(self.records + [record]))
        self.assertFalse(check.evaluate(["invalid JSON"], 183, self.approved)[0])
        self.assertFalse(check.evaluate(["{}"], 183, self.approved)[0])

    def test_scanner_decoder_dedup_never_changes_exact_identity(self):
        for decoder in check.KNOWN_DECODERS:
            with self.subTest(decoder=decoder):
                record = self.records[-1] | {"DecoderName": decoder}
                self.assertTrue(self.evaluate([record]))
                self.assertFalse(self.evaluate([record | {"Raw": "different"}]))
        self.assertFalse(self.evaluate([self.records[-1] | {"DecoderName": "UNRECOGNIZED"}]))

    def test_squashed_draft_object_absent_does_not_allow_its_match(self):
        # Squash + branch deletion makes the third historical Git object
        # unreachable, but its exact DSN is still checked in current files.
        old = {key: value for key, value in self.approved.items() if key != check.PG_TEST[:4]}
        self.assertEqual((True, 2), check.evaluate([json.dumps(r) for r in self.records[:2]], 183, old))
        self.assertFalse(check.evaluate([json.dumps(self.records[-1])], 183, old)[0])
        with patch.object(check.subprocess, "run") as run:
            run.return_value.returncode = 128
            self.assertIsNone(check.optional_test_history())
            run.return_value.returncode = 1
            with self.assertRaises(ValueError):
                check.optional_test_history()

    def test_current_retired_dsn_is_detected_by_digest_without_draft_history(self):
        import hashlib
        fake = self.values[-1].encode()
        digest = hashlib.sha256(fake).digest()
        with patch.object(check.subprocess, "run") as run:
            run.return_value.returncode = 0
            run.return_value.stdout = b"some-other-match\n" + fake + b"\n"
            self.assertFalse(check.synthetic_dsn_absent(digest))
            run.return_value.stdout = b"some-other-match\n"
            self.assertTrue(check.synthetic_dsn_absent(digest))
            run.return_value.returncode = 1
            self.assertTrue(check.synthetic_dsn_absent(digest))
            run.return_value.returncode = 128
            self.assertFalse(check.synthetic_dsn_absent(digest))

    def test_current_reintroduction_or_git_failure_is_blocked(self):
        with patch.object(check.subprocess, "run") as run:
            for status, expected in [(0, False), (1, True), (2, False), (128, False)]:
                run.return_value.returncode = status
                self.assertEqual(expected, check.current_values_absent(self.values))
            args = run.call_args.args[0]
            self.assertNotIn(self.values[1], args)
            self.assertNotIn(self.values[2], args)
            self.assertIn(self.values[2], run.call_args.kwargs["input"])


if __name__ == "__main__":
    unittest.main()

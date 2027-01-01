#!/usr/bin/env python3
"""Exercise the local Makefile without connecting to any service or database."""

import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest


class MakeQualityTest(unittest.TestCase):
    def setUp(self):
        self.fixture = tempfile.TemporaryDirectory()
        self.addCleanup(self.fixture.cleanup)
        self.root = Path(self.fixture.name).resolve()
        shutil.copyfile(Path(__file__).resolve().parents[2] / "Makefile", self.root / "Makefile")
        (self.root / "apps/api").mkdir(parents=True)
        (self.root / "bin").mkdir()
        self.log = self.root / "calls.log"
        self.env = {**{k: v for k, v in os.environ.items() if k not in {"MAKEFLAGS", "MFLAGS", "MAKEOVERRIDES"}}, "PATH": f"{self.root / 'bin'}:{os.environ['PATH']}", "CALL_LOG": str(self.log)}
        self.stub("php", 'printf "php|%s|%s\\n" "$PWD" "$*" >> "$CALL_LOG"\nexit "${PHP_STATUS:-0}"')
        self.stub("npm", 'printf "npm|%s|%s\\n" "$PWD" "$*" >> "$CALL_LOG"\nexit "${NPM_STATUS:-0}"')

    def stub(self, name, body):
        path = self.root / "bin" / name
        path.write_text(f"#!/bin/sh\n{body}\n")
        path.chmod(0o700)

    def run_target(self, target, **statuses):
        return subprocess.run(["make", "--no-print-directory", target], cwd=self.root, env={**self.env, **statuses}, capture_output=True, text=True)

    def test_api_uses_composer_installed_phpunit_from_api_root(self):
        result = self.run_target("test-api")
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertEqual(f"php|{self.root / 'apps/api'}|vendor/bin/phpunit", self.log.read_text().strip())

    def test_web_failure_blocks_web_target(self):
        result = self.run_target("test-web", NPM_STATUS="17")
        self.assertNotEqual(0, result.returncode)
        self.assertIn("npm|", self.log.read_text())

    def test_web_failure_blocks_combined_test_target(self):
        result = self.run_target("test", NPM_STATUS="17")
        self.assertNotEqual(0, result.returncode)
        calls = self.log.read_text()
        self.assertIn("php|", calls)
        self.assertIn("npm|", calls)

    def test_api_failure_blocks_combined_test_target(self):
        result = self.run_target("test", PHP_STATUS="16")
        self.assertNotEqual(0, result.returncode)
        self.assertNotIn("npm|", self.log.read_text())


if __name__ == "__main__":
    unittest.main()

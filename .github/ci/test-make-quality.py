#!/usr/bin/env python3
"""Exercise the local Makefile without connecting to any service or database."""

import os
from pathlib import Path
import shutil
import secrets
import subprocess
import tempfile
import unittest


class MakeQualityTest(unittest.TestCase):
    def setUp(self):
        self.fixture = tempfile.TemporaryDirectory()
        self.addCleanup(self.fixture.cleanup)
        self.root = Path(self.fixture.name).resolve()
        shutil.copyfile(Path(__file__).resolve().parents[2] / "Makefile", self.root / "Makefile")
        (self.root / ".github/ci").mkdir(parents=True)
        shutil.copyfile(Path(__file__).with_name("require-disposable-db.py"), self.root / ".github/ci/require-disposable-db.py")
        (self.root / "apps/api").mkdir(parents=True)
        (self.root / "bin").mkdir()
        self.log = self.root / "calls.log"
        self.env = {**{k: v for k, v in os.environ.items() if k not in {"MAKEFLAGS", "MFLAGS", "MAKEOVERRIDES", "APP_ENV", "DATABASE_URL", "DATABASE_TEST_URL", "TEST_TOKEN", "LUMES_CONFIRM_DISPOSABLE_DB"}}, "PATH": f"{self.root / 'bin'}:{os.environ['PATH']}", "CALL_LOG": str(self.log)}
        self.stub("php", 'printf "php|%s|%s\\n" "$PWD" "$*" >> "$CALL_LOG"\nexit "${PHP_STATUS:-0}"')
        self.stub("npm", 'printf "npm|%s|%s\\n" "$PWD" "$*" >> "$CALL_LOG"\nexit "${NPM_STATUS:-0}"')

    def stub(self, name, body):
        path = self.root / "bin" / name
        path.write_text(f"#!/bin/sh\n{body}\n")
        path.chmod(0o700)

    def run_target(self, target, **statuses):
        return subprocess.run(["make", "--no-print-directory", target], cwd=self.root, env={**self.env, **statuses}, capture_output=True, text=True)

    @staticmethod
    def synthetic_db_url(host="127.0.0.1", database="lume_disposable", port=55497, query=""):
        # Ephemeral test-only value, generated in-memory; never a configured credential.
        authority = f"fixture:{secrets.token_hex(16)}@{host}:{port}"
        return f"postgresql://{authority}/{database}{query}"

    def test_fixture_setup_and_reset_refuse_implicit_database(self):
        for target in ("db-setup", "db-reset"):
            with self.subTest(target=target):
                result = self.run_target(target)
                self.assertNotEqual(0, result.returncode)
                self.assertFalse(self.log.exists(), "database command must never run")

    def test_fixture_setup_and_reset_refuse_remote_and_ambiguous_urls(self):
        for url in (
            self.synthetic_db_url(host="db.example.invalid"),
            self.synthetic_db_url(database="lume_galicia"),
            self.synthetic_db_url(query="?host=db.example.invalid"),
        ):
            for target in ("db-setup", "db-reset"):
                with self.subTest(target=target, scenario="unapproved_database_url"):
                    result = self.run_target(target, APP_ENV="test", DATABASE_URL=url, DATABASE_TEST_URL=url, LUMES_CONFIRM_DISPOSABLE_DB="YES")
                    self.assertNotEqual(0, result.returncode)
                    self.assertFalse(self.log.exists(), "database command must never run")

    def test_fixture_reset_requires_confirmation_and_consistent_test_context(self):
        url = self.synthetic_db_url()
        safe = {"APP_ENV": "test", "DATABASE_URL": url, "DATABASE_TEST_URL": url, "LUMES_CONFIRM_DISPOSABLE_DB": "YES"}
        for overrides in (
            {"LUMES_CONFIRM_DISPOSABLE_DB": ""},
            {"APP_ENV": "prod"},
            {"DATABASE_URL": self.synthetic_db_url(database="other")},
            {"TEST_TOKEN": "unexpected"},
            {"DATABASE_URL": url + "?dbname=other", "DATABASE_TEST_URL": url + "?dbname=other"},
        ):
            with self.subTest(overrides=overrides):
                result = self.run_target("db-reset", **{**safe, **overrides})
                self.assertNotEqual(0, result.returncode)
                self.assertFalse(self.log.exists(), "database command must never run")
                self.assertNotIn(url, result.stderr)

    def test_explicit_disposable_database_preserves_fixture_setup_and_reset(self):
        url = self.synthetic_db_url(query="?serverVersion=17&charset=utf8")
        for target in ("db-setup", "db-reset"):
            with self.subTest(target=target):
                result = self.run_target(target, APP_ENV="test", DATABASE_URL=url, DATABASE_TEST_URL=url, LUMES_CONFIRM_DISPOSABLE_DB="YES")
                self.assertEqual(0, result.returncode, result.stderr)
                calls = self.log.read_text()
                self.assertIn("doctrine:migrations:migrate", calls)
                self.assertIn("doctrine:fixtures:load", calls)
                if target == "db-reset":
                    self.assertIn("doctrine:database:drop", calls)
                self.log.unlink()

    def test_default_stack_uses_the_modern_isolated_project(self):
        self.stub("docker", 'printf "docker|%s\n" "$*" >> "$CALL_LOG"')
        expected = "docker|compose --project-name lume-modern-local -f infra/docker/docker-compose.yml"
        for target, command in (("up", "up -d --build --wait"), ("down", "down"), ("logs", "logs -f")):
            with self.subTest(target=target):
                result = self.run_target(target)
                self.assertEqual(0, result.returncode, result.stderr)
                self.assertEqual(f"{expected} {command}", self.log.read_text().strip())
                self.log.unlink()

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

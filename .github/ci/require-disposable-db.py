#!/usr/bin/env python3
"""Fail closed before local Makefile targets that purge a database."""

import os
import re
import sys
from urllib.parse import parse_qsl, urlsplit


def approved_disposable_database() -> bool:
    if os.environ.get("LUMES_CONFIRM_DISPOSABLE_DB") != "YES" or os.environ.get("APP_ENV") != "test":
        return False
    url = os.environ.get("DATABASE_TEST_URL", "")
    if not url or url != os.environ.get("DATABASE_URL") or os.environ.get("TEST_TOKEN"):
        return False
    try:
        parsed = urlsplit(url)
        if (
            parsed.scheme != "postgresql"
            or parsed.hostname not in {"127.0.0.1", "::1", "localhost"}
            or not parsed.port
            or not parsed.username
            or not parsed.password
            or parsed.fragment
            or not re.fullmatch(r"/[a-z][a-z0-9_]{0,40}_disposable", parsed.path)
        ):
            return False
        seen = set()
        for name, value in parse_qsl(parsed.query, strict_parsing=True):
            if name in seen or name not in {"serverVersion", "charset"}:
                return False
            if name == "serverVersion" and not re.fullmatch(r"[0-9]+(?:\.[0-9]+)?", value):
                return False
            if name == "charset" and value.lower() != "utf8":
                return False
            seen.add(name)
    except (ValueError, UnicodeError):
        return False
    return True


if __name__ == "__main__":
    if not approved_disposable_database():
        print("Refused: fixture/reset targets require explicit opt-in, APP_ENV=test, and matching local disposable PostgreSQL test URLs. See docs/development/local-quality.md.", file=sys.stderr)
        sys.exit(1)
    print("Explicit disposable test database selected. No connection has been made by the guard.")

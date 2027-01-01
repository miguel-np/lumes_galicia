"""Evaluate TruffleHog's complete JSONL output without exposing credentials."""
from __future__ import annotations

import hmac
import json
import re
import subprocess
import sys
from pathlib import Path

# Owner confirmed on 2027-01-01 that these two immutable historical
# fixtures were exclusively local development/test values and never real
# credentials. The exact blob, commit, file, line, detector and raw match
# are required. No detector, path, branch or future occurrence is exempt.
JWT = (
    "PhraseAccessToken", "601acb6264f24b7f9b20ecbadc940a67a0e274ce",
    "apps/api/phpunit.xml.dist", 62, "58942b9546bc8cf51d3bea12fe0cccc48ed8ec2e",
)
PG = (
    "Postgres", "031d66a2220f3f58fa2a640575aa650e6de6ca69",
    "infra/docker/docker-compose.yml", 50, "0ecd460eeaf4fa5d10d24f16f1acfae6e0af94ad",
)


def historical_line(entry: tuple[str, str, str, int, str]) -> str:
    _, commit, path, line, blob = entry
    spec = f"{commit}:{path}"
    resolved = subprocess.run(
        ["git", "rev-parse", spec], check=True, capture_output=True, text=True,
    ).stdout.strip()
    if resolved != blob:
        raise ValueError("Historical fixture blob did not match")
    content = subprocess.run(
        ["git", "cat-file", "blob", resolved], check=True, capture_output=True, text=True,
    ).stdout
    return content.splitlines()[line - 1]


def fixture_values(jwt_line: str, pg_line: str) -> tuple[dict[tuple, str], list[str]]:
    jwt = re.search(r'name="JWT_PASSPHRASE"\s+value="([a-z0-9]{64})"', jwt_line)
    pg = re.search(r"(postgresql://lume:([^@\s]+)@postgres:5432)/", pg_line)
    if jwt is None or pg is None:
        raise ValueError("Historical fixture did not match expected format")
    # TruffleHog v3.101.0 Postgres Raw is a normalized URI without the
    # database path/query; PhraseAccessToken Raw is the detected token.
    return {JWT[:4]: jwt[1], PG[:4]: pg[1]}, [jwt[1], pg[2]]


def current_values_absent(values: list[str]) -> bool:
    # Also check the current tracked content independently of TruffleHog
    # history deduplication. Never put a credential in command arguments.
    result = subprocess.run(
        ["git", "grep", "-F", "-q", "-f", "-", "--"],
        input="\n".join(values) + "\n", text=True, capture_output=True,
    )
    return result.returncode == 1


def evaluate(lines: list[str], status: int, approved: dict[tuple, str]) -> tuple[bool, int]:
    if status not in (0, 183):
        return False, 0
    count = 0
    for line in lines:
        if not line.strip():
            continue
        try:
            result = json.loads(line)
            git = result["SourceMetadata"]["Data"]["Git"]
            key = (result["DetectorName"], git["commit"], git["file"], git["line"])
            raw = result["Raw"]
            matched = approved.get(key)
            if (
                matched is None
                or result.get("Verified") is not False
                or result.get("DecoderName") != "PLAIN"
                or not isinstance(raw, str)
                or not hmac.compare_digest(raw, matched)
            ):
                # Do not print untrusted scanner fields that may contain a secret.
                return False, count
            raw_v2 = result.get("RawV2", "")
            if raw_v2 and (not isinstance(raw_v2, str) or not hmac.compare_digest(raw_v2, raw)):
                return False, count
            count += 1
        except (ValueError, KeyError, TypeError):
            return False, count
    # Inconsistent exit code/output is a scanner failure, not a clean scan.
    return (status == 0 and count == 0 or status == 183 and count > 0), count


def main() -> int:
    try:
        approved, values = fixture_values(historical_line(JWT), historical_line(PG))
        if not current_values_absent(values):
            print("Current tracked tree still contains a retired local fixture or could not be checked.", file=sys.stderr)
            return 1
        ok, count = evaluate(Path(sys.argv[1]).read_text().splitlines(), int(sys.argv[2]), approved)
    except (OSError, ValueError, IndexError, subprocess.SubprocessError):
        print("Secret scan could not be safely evaluated.", file=sys.stderr)
        return 1
    if not ok:
        print("Secret scan has an unapproved finding or failed; no credential values printed.", file=sys.stderr)
        return 1
    print(f"Secret scan passed; {count} exact historical local fixture records documented.")
    return 0


if __name__ == "__main__":
    sys.exit(main())

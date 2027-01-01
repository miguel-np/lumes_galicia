"""Evaluate TruffleHog's complete JSONL output without exposing credentials."""
from __future__ import annotations

import hashlib
import hmac
import json
import re
import subprocess
import sys
from pathlib import Path

# Owner confirmed on 2027-01-01 that the first two immutable historical
# fixtures were exclusively local development/test values and never real
# credentials. The third is a synthetic value created in our own scanner
# test; the owner explicitly approved documenting that exact match as well.
# Exact blob, commit, file, line, detector and raw match are required.
# No detector, path, branch or future occurrence is exempt.
JWT = (
    "PhraseAccessToken", "601acb6264f24b7f9b20ecbadc940a67a0e274ce",
    "apps/api/phpunit.xml.dist", 62, "58942b9546bc8cf51d3bea12fe0cccc48ed8ec2e",
)
PG = (
    "Postgres", "031d66a2220f3f58fa2a640575aa650e6de6ca69",
    "infra/docker/docker-compose.yml", 50, "0ecd460eeaf4fa5d10d24f16f1acfae6e0af94ad",
)
PG_TEST = (
    "Postgres", "31c4df4721a072911b941507fe4abee98f9d8672",
    ".github/ci/test-secret-scan.py", 16, "16bbe47c76f9897a309abd4045e5ff25239dc003",
)

# TruffleHog 3.101.0 scans multiple decoded representations and deduplicates
# identical findings. The selected decoder can vary even for the same
# literal source and exact normalized raw match. Reject unknown decoders.
KNOWN_DECODERS = ("PLAIN", "BASE64", "UTF16", "ESCAPED_UNICODE", "HTML")
# SHA-256 of the retired synthetic test DSN; independent of Git object reachability.
PG_TEST_DIGEST = bytes([160, 11, 86, 184, 210, 233, 208, 218, 34, 181, 170, 204, 117, 115, 14, 57, 204, 210, 29, 193, 206, 23, 134, 241, 57, 100, 248, 108, 234, 96, 214, 44])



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


def fixture_values(jwt_line: str, pg_line: str, pg_test_line: str | None = None) -> tuple[dict[tuple, str], list[str]]:
    jwt = re.search(r'name="JWT_PASSPHRASE"\s+value="([a-z0-9]{64})"', jwt_line)
    pg = re.search(r"(postgresql://lume:([^@\s]+)@postgres:5432)/", pg_line)
    if jwt is None or pg is None:
        raise ValueError("Historical fixture did not match expected format")
    approved = {JWT[:4]: jwt[1], PG[:4]: pg[1]}
    values = [jwt[1], pg[2]]
    # The scanner's normalized Postgres Raw omits database path and query.
    # A squash merge may discard the draft-only synthetic test commit. Only
    # authorize it when its exact immutable Git object is actually present.
    if pg_test_line is not None:
        pg_test = re.search(r"(postgresql://lume:([^@\s]+)@postgres:5432)/test", pg_test_line)
        if pg_test is None:
            raise ValueError("Historical scanner test fixture did not match")
        approved[PG_TEST[:4]] = pg_test[1]
        values.append(pg_test[1])
    return approved, values


def optional_test_history() -> str | None:
    result = subprocess.run(
        ["git", "cat-file", "-e", PG_TEST[1] + "^{commit}"],
        capture_output=True,
    )
    if result.returncode == 0:
        line = historical_line(PG_TEST)
        raw = re.search(r"(postgresql://lume:([^@\s]+)@postgres:5432)/test", line)
        if raw is None or not hmac.compare_digest(hashlib.sha256(raw[1].encode()).digest(), PG_TEST_DIGEST):
            raise ValueError("Historical test fixture fingerprint does not match")
        return line
    if result.returncode == 128:
        # The first two required historical objects were checked beforehand.
        # With a pruned draft commit the scanner cannot have a legitimate
        # finding at that commit, so do not add it to the approved set.
        return None
    raise ValueError("Could not check the historical test commit")


def synthetic_dsn_absent(digest: bytes = PG_TEST_DIGEST) -> bool:
    # Independently detect the exact retired fake DSN even after squash and
    # branch removal. Capture matches privately, never emit scanner values.
    result = subprocess.run(
        ["git", "grep", "-a", "-o", "-h", "-E", r"postgresql://lume:[^@[:space:]]+@postgres:5432", "--"],
        capture_output=True,
    )
    if result.returncode == 1:
        return True
    if result.returncode != 0:
        return False
    return not any(hmac.compare_digest(hashlib.sha256(match).digest(), digest) for match in result.stdout.splitlines())


def current_values_absent(values: list[str]) -> bool:
    # Also check the current tracked content independently of TruffleHog
    # history deduplication. Never put a credential in command arguments.
    result = subprocess.run(
        ["git", "grep", "-F", "-q", "-f", "-", "--"],
        input="\n".join(values) + "\n", text=True, capture_output=True,
    )
    return result.returncode == 1


def evaluate(lines: list[str], status: int, approved: dict[tuple, str], diagnostics: bool = False) -> tuple[bool, int]:
    if status not in (0, 183):
        if diagnostics:
            print(f"Scanner exit status {status}; expected 0 or 183.", file=sys.stderr)
        return False, 0
    count = 0
    failed = False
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
                or result.get("DecoderName") not in KNOWN_DECODERS
                or not isinstance(raw, str)
                or not hmac.compare_digest(raw, matched)
            ):
                # Report only fixed diagnostic booleans and non-secret
                # fingerprints. Never emit raw scanner text or credential data.
                if diagnostics:
                    detector, commit, file, line_number = key
                    safe_commit = commit if isinstance(commit, str) and re.fullmatch(r"[a-f0-9]{40}", commit) else "unknown"
                    safe_detector = detector if detector in ("PhraseAccessToken", "Postgres") else "other"
                    path_fingerprint = hashlib.sha256(str(file).encode()).hexdigest()[:16]
                    decoder = result.get("DecoderName")
                    safe_decoder = decoder if decoder in KNOWN_DECODERS else "other"
                    print(
                        f"Unmatched record: detector={safe_detector} commit={safe_commit} "
                        f"path_fingerprint={path_fingerprint} line={line_number if type(line_number) is int else 'unknown'} "
                        f"exact_location={matched is not None} unverified={result.get('Verified') is False} "
                        f"decoder={safe_decoder} plain={result.get('DecoderName') == 'PLAIN'} raw_matches="
                        f"{matched is not None and isinstance(raw, str) and hmac.compare_digest(raw.encode(), matched.encode())}",
                        file=sys.stderr,
                    )
                failed = True
                continue
            raw_v2 = result.get("RawV2", "")
            if raw_v2 and (not isinstance(raw_v2, str) or not hmac.compare_digest(raw_v2, raw)):
                if diagnostics:
                    print("Unmatched secondary raw value.", file=sys.stderr)
                failed = True
                continue
            count += 1
        except (ValueError, KeyError, TypeError):
            if diagnostics:
                print("Malformed scanner result.", file=sys.stderr)
            failed = True
    # Inconsistent exit code/output is a scanner failure, not a clean scan.
    if diagnostics:
        print(f"Exact approved records: {count}; unmatched/malformed records: {failed}.", file=sys.stderr)
    return (not failed and (status == 0 and count == 0 or status == 183 and count > 0)), count


def main() -> int:
    try:
        approved, values = fixture_values(historical_line(JWT), historical_line(PG), optional_test_history())
        if not current_values_absent(values) or not synthetic_dsn_absent():
            print("Current tracked tree still contains a retired local fixture or could not be checked.", file=sys.stderr)
            return 1
        ok, count = evaluate(Path(sys.argv[1]).read_text().splitlines(), int(sys.argv[2]), approved, diagnostics=True)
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

# Runtime SBOM verification (local CI, #145)

The already-required Trivy vulnerability scan remains unchanged: fail on
HIGH/CRITICAL, including unfixed findings. After it passes, the pinned
Trivy installation generates a separate CycloneDX component inventory of
that same local runtime image. The verifier rejects missing/empty/malformed
documents and checks the Trivy image ID against docker image inspect of
the exact image, then reports component count and SHA-256 in the job log
and summary. Failure to generate or validate the inventory fails the
matrix job; no scanner is suppressed.

To reproduce for any locally built scan image:

    trivy image --format cyclonedx --output sbom.json lume-api:scan
    python3 .github/ci/verify-image-sbom.py sbom.json "$(docker image inspect --format '{{.Id}}' lume-api:scan)"

The SBOM stays in the isolated runner for this quality check. The workflow
does not upload it, request additional artifact storage, deploy or publish
images, given the past artifact quota failure. The exact command can
regenerate the file from the same locally built image; the log records its
identity/count/hash, not a downloadable retained SBOM. The existing
Composer/npm/Python audits continue to cover the dependency inventories.

References: Trivy v0.70.0 SBOM documentation and pinned action already used
by the required scan.

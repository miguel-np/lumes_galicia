# Same patched Redis build in local/CI/actual runtime smoke and scanning.
# Alpine's signed v3.23 packages fix the three BusyBox advisories.
FROM redis:8-alpine@sha256:7c001f908c1ff6b7cb87fabf75dce17abea4de0f4a4a1e26d94a43a7c2a4ddb2
RUN apk add --no-cache busybox=1.37.0-r34 busybox-binsh=1.37.0-r34 ssl_client=1.37.0-r34 \
    && for package in busybox busybox-binsh ssl_client; do \
        apk info -v "$package" | grep -Fx "$package-1.37.0-r34" || exit 1; \
    done

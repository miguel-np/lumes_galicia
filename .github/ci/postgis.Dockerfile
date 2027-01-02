# Local development and CI only; never push or deploy this image.
# The official Debian image reports unfixed high/critical vulnerabilities.
# Use signed Wolfi packages and the upstream Docker-compatible entrypoint,
# without its unused privileged gosu dependency. The runtime runs non-root.
# PostGIS 3.7.1 requires the GEOS 3.15 C API. Wolfi can otherwise resolve
# the shared libgeos_c.so.1 SONAME to 3.12, which lacks required symbols.
FROM cgr.dev/chainguard/wolfi-base:latest@sha256:b21adfae7b9dbb0d111b082ad484b38ec007d86b3bdc5b67b2bdeafbeebb82d1
RUN apk upgrade --no-cache \
    && apk add --no-cache \
        postgresql-19=19.0-r3 postgresql-19-client=19.0-r3 \
        postgresql-19-oci-entrypoint-compat-base=19.0-r3 \
        postgis-19=3.7.1-r0 geos-3.15=3.15.1-r0 coreutils posix-libc-utils-bin-2.44=2.44-r43 \
    && apk info -v | grep -Fx 'postgis-19-3.7.1-r0' \
    && apk info -v | grep -Fx 'geos-3.15-3.15.1-r0' \
    && getent passwd 65532 >/dev/null \
    && mkdir -p /var/lib/postgresql/19/docker /docker-entrypoint-initdb.d /var/run/postgresql \
    && chown -R 65532:65532 /var/lib/postgresql /var/run/postgresql \
    && chmod 0700 /var/lib/postgresql/19/docker
ENV PG_MAJOR=19 PGDATA=/var/lib/postgresql/19/docker LANG=C.UTF-8
COPY .github/ci/postgis-init.sql /docker-entrypoint-initdb.d/10-postgis.sql
USER 65532:65532
RUN --network=none postgres --version | grep -E '^postgres \(PostgreSQL\) 19\.0$'
EXPOSE 5432
ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
# The upstream entrypoint clears PGHOST while initializing the database.
# Keep both client and server on the Wolfi compiled default socket (/tmp).
CMD ["postgres"]

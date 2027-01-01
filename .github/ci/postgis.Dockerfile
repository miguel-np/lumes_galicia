# Local development and CI only; never push or deploy this image.
# Docker upstream's 19-3.7 digest predates the 3.7.1 security/bug-fix release.
# Use the signed PGDG repository already configured by that official base.
FROM postgis/postgis:19-3.7@sha256:be7283bbe397ca1462e9706e9d667be18792332f9e14bac07f7562f7731a5201
ENV POSTGIS_VERSION=3.7.1+dfsg-1.pgdg13+1
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        postgresql-19-postgis-3=3.7.1+dfsg-1.pgdg13+1 \
        postgresql-19-postgis-3-scripts=3.7.1+dfsg-1.pgdg13+1 \
    && test "$(dpkg-query -W -f='${Version}' postgresql-19-postgis-3)" = '3.7.1+dfsg-1.pgdg13+1' \
    && test "$(dpkg-query -W -f='${Version}' postgresql-19-postgis-3-scripts)" = '3.7.1+dfsg-1.pgdg13+1' \
    && rm -rf /var/lib/apt/lists/*

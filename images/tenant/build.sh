#!/usr/bin/env bash
# build.sh [versi...]  - bangun image tenant. Default: 8.3 8.4. Jalankan di LOQ, BUKAN di VivoBook
# (install-php-extensions mengompilasi intl/gd: berat untuk CPU/RAM/HDD server produksi).
set -euo pipefail
cd "$(dirname "$0")"
ENGINE="${ENGINE:-$(command -v docker >/dev/null 2>&1 && echo docker || echo podman)}"
IMG_BASE="${IMG_BASE:-docker.io/gilanglab/laravel-tenant}"
VERSIONS="${*:-8.3 8.4}"

FORMAT_ARG=()
# Podman: format OCI membuang HEALTHCHECK; paksa format docker agar healthcheck dari base tetap ada.
[ "$ENGINE" = podman ] && FORMAT_ARG=(--format docker)

for v in $VERSIONS; do
  echo "== build $IMG_BASE:$v ($ENGINE) =="
  "$ENGINE" build "${FORMAT_ARG[@]}" \
    --build-arg PHP_VERSION="$v" \
    --build-arg TENANT_UID="${TENANT_UID:-1000}" \
    --build-arg TENANT_GID="${TENANT_GID:-1000}" \
    -t "$IMG_BASE:$v" -f Dockerfile .
done
"$ENGINE" images --format 'table {{.Repository}}\t{{.Tag}}\t{{.Size}}' | grep -E 'REPOSITORY|laravel-tenant'

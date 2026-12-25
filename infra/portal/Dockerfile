# GilangLab Hosting - image portal (Stage 1I memakai image ini di /srv/paas/infra).
# Portal menjalankan git clone saat deploy (Stage 1G) sehingga butuh git +
# openssh-client (deploy key Fase 2). Berjalan sebagai uid 1000:1000 —
# WAJIB sama dengan uid tenant agar folder /srv/paas/tenants/{id} yang
# dibuat portal bisa ditulis container tenant www-data (lihat HANDOFF).
#
# Build (di LOQ, bukan VivoBook; --format docker agar HEALTHCHECK tidak hilang):
#   podman build --format docker -f infra/portal/Dockerfile -t docker.io/gilanglab/portal:8.3 .
# Worker: service terpisah dengan entrypoint override di compose:
#   entrypoint: ["php", "artisan", "queue:work", "--queue=deploys", ...]
FROM docker.io/serversideup/php:8.3-fpm-nginx

USER root
RUN apt-get update \
    && apt-get install -y --no-install-recommends git openssh-client \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-serversideup-set-id www-data 1000:1000 \
    && docker-php-serversideup-set-file-permissions --owner 1000:1000 --service nginx

ENV AUTORUN_ENABLED=false

WORKDIR /var/www/html
USER www-data

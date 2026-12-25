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
    && apt-get install -y --no-install-recommends git openssh-client mariadb-client \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-serversideup-set-id www-data 1000:1000 \
    && docker-php-serversideup-set-file-permissions --owner 1000:1000 --service nginx

# Kode portal di-COPY ke image (keputusan Stage 1I) — JANGAN bind mount repo
# ke /srv/paas di produksi. .env tidak ikut (.dockerignore); kredensial
# datang dari environment compose. Dependencies production-only.
COPY . /var/www/html
RUN cd /var/www/html \
    && rm -f public/hot \
    && composer install --no-dev --optimize-autoloader --prefer-dist --no-interaction \
    && mkdir -p storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache \
    && chown -R www-data:www-data /var/www/html

ENV AUTORUN_ENABLED=false \
    S6_YES_I_WANT_A_WORLD_WRITABLE_RUN_BECAUSE_KUBERNETES=1

WORKDIR /var/www/html
USER www-data

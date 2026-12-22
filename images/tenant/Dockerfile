# GilangLab Hosting - image tenant (Fase 0c)
# ADR-11: satu Dockerfile berparameter, BUKAN turunan katiber-app:custom (image itu hanya PHP 8.3).
# ADR-12: tanpa LibreOffice/tesseract/poppler. Ekstensi tambahan: gd exif intl bcmath.
#
# Build : ./build.sh            (membangun :8.3 dan :8.4)
# Uji   : ./test-image.sh       (jalankan dengan limit seperti produksi)
ARG PHP_VERSION=8.3
FROM docker.io/serversideup/php:${PHP_VERSION}-fpm-nginx

ARG PHP_VERSION
ARG TENANT_UID=1000
ARG TENANT_GID=1000

# set-id dan set-file-permissions harus dijalankan sebagai root saat build (bukan saat runtime).
USER root
RUN install-php-extensions gd exif intl bcmath \
    && docker-php-serversideup-set-id www-data ${TENANT_UID}:${TENANT_GID} \
    && docker-php-serversideup-set-file-permissions --owner ${TENANT_UID}:${TENANT_GID} --service nginx

# Default aman untuk paket terkecil. Portal meng-override per paket lewat env saat membuat container.
# pm.process_idle_timeout memakai default PHP-FPM (10s); diverifikasi oleh test-image.sh.
# S6_YES_...: izinkan /run world-writable (tmpfs mode=1777 dari kontrak runtime) agar s6-overlay
# preinit tidak exit 100 di bawah no-new-privileges. Tmpfs sendiri TIDAK bisa di-ENV-kan ke image.
ENV PHP_FPM_PM_CONTROL=ondemand \
    PHP_FPM_PM_MAX_CHILDREN=3 \
    PHP_FPM_PM_MAX_REQUESTS=500 \
    PHP_MEMORY_LIMIT=128M \
    PHP_OPCACHE_ENABLE=1 \
    PHP_OPCACHE_MEMORY_CONSUMPTION=64 \
    AUTORUN_ENABLED=false \
    S6_YES_I_WANT_A_WORLD_WRITABLE_RUN_BECAUSE_KUBERNETES=1

LABEL org.opencontainers.image.title="GilangLab Laravel tenant" \
      org.opencontainers.image.description="Runtime Laravel untuk satu tenant GilangLab Hosting (nginx + PHP-FPM, non-root)" \
      io.gilanglab.php-version="${PHP_VERSION}"

USER www-data

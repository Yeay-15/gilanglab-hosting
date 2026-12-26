#!/usr/bin/env bash
# Perintah recreate Portainer di server produksi (dari docker inspect, sesi #49).
# Sengaja: hanya loopback + restart=no (nyala hanya saat dibutuhkan).
# Memegang /var/run/docker.sock mentah == akses root ke host: jangan publish port.
set -euo pipefail

docker run -d \
  --name portainer \
  --restart=no \
  -p 127.0.0.1:9000:9000 \
  -v /var/run/docker.sock:/var/run/docker.sock \
  -v portainer_data:/data \
  portainer/portainer-ce:latest

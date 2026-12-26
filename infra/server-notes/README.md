# Server Notes — VivoBook (produksi)

> Dokumentasi konfigurasi layanan **eksisting** di server produksi
> (`hadikosyah-VivoBook-14-ASUS-Laptop-X441MAR-X441MA`, Linux Mint 22.3,
> Docker 29.8.0). Nilai rahasia diganti `***`. Terakhir disinkronkan sesi #49.

## Layanan eksisting & cara mengubahnya (tiga jalur berbeda!)

| Layanan | Dikelola lewat | File definisi | Catatan |
|---|---|---|---|
| `katiber_app` | Docker Compose di host | `/home/hadikosyah/docker/katiber/sistem-administrasi-organisasi/docker-compose.yaml` (salinan: `katiber-app.compose.yaml`) | Bind mount kode `.:/var/www/html`; limit 384m; port hanya `127.0.0.1:8081` |
| `katiber_db` | **Stack Portainer** `katiber-web` | Di dalam volume Portainer: `/var/lib/docker/volumes/portainer_data/_data/compose/1/docker-compose.yml` (path `/data/compose/1/...` hanya ada di dalam container Portainer) | Ubah lewat UI Portainer (Portainer harus menyala). `docker update` hanyaRuntime, hilang saat recreate. Ringkasan: `katiber-db.stack.md` |
| `portainer` | `docker run` manual | Perintah recreate: `portainer.docker-run.sh` | `restart=no` (sengaja mati saat idle), hanya `127.0.0.1:9000`, memegang `docker.sock` mentah — jangan expose |

Uji regresi setelah menyentuh salah satunya: `curl -sI https://katiberlsmacut.my.id` harus **200**.

## zram

`/etc/systemd/zram-generator.conf` — salinan: `zram-generator.conf`.
zram 1024 MB zstd prio 100 di atas `/swapfile` 4 GB (prio −1) di HDD.

## Cloudflare Tunnel

`/etc/cloudflared/config.yml` — salinan terredaksi: `cloudflared.config.yml`
(UUID tunnel ditampilkan; file kredensial `~/.cloudflared/<uuid>.json`
**tidak** boleh masuk repo). Urutan ingress penting: hostname spesifik
dulu, wildcard `*.gilanglab.web.id`, dan `http_status:404` **terakhir**
(catch-all di tengah membuat entri setelahnya tidak pernah cocok —
terbukti sesi #33).

## Stack GilangLab (bukan server-notes, di folder induk)

`../compose.yaml` (caddy, docker_socket_proxy **terpin digest sejak sesi #49**,
paas_shared_db, portal, worker, scheduler), `../caddy/Caddyfile`,
`../mariadb/paas.cnf`, `../firewall/` (unit systemd `paas-firewall.service`),
`../portal/Dockerfile`.

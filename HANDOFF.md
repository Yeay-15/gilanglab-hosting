# HANDOFF — GilangLab Hosting (Mini-PaaS Laravel Self-Hosted)

> Single Source of Truth lintas sesi pengembangan. Baca file ini **sebelum** menyentuh apa pun, update **sebelum** sesi berakhir.

## 1. Header & Snapshot Status

| Item | Nilai |
|---|---|
| **Tanggal update terakhir** | 2026-12-23 (sesi #30) |
| **Fase aktif** | Fase 0 selesai kecuali keputusan target RAM: hardening, zram, stack infra, firewall tenant (termasuk dua kali reboot) **dan image tenant (0c) terpasang dan teruji di VivoBook/Docker** (2026-12-23: `test-image.sh` 13 lulus/0 gagal untuk `:8.3` dan `:8.4`, termasuk asersi limit/memswap/pids/tmpfs). Fase 1a fondasi domain selesai sesi #25; Stage 1B selesai sesi #26; Stage 1C selesai sesi #27; Stage 1D selesai sesi #28; Stage 1E selesai sesi #29; Stage 1F (`CaddyRouteManager`) selesai sesi #30 (unit test + siklus manual nyata: route host terdaftar, Caddy terpasang ke network tenant, HTTP 200 lewat Caddy, bertahan setelah restart Caddy); lanjut Stage 1G (pipeline deploy) di LOQ. Push GitHub pertama sukses sesi #27 (`origin/main` tracking). |
| **Status keseluruhan** | **~15% fitur portal.** Fondasi data (sesi #25) + auth Breeze, middleware role, Tailwind v4/DaisyUI 5/Alpine (sesi #26): `php artisan test` **34 lulus**, `npm run build` sukses, Pint bersih. Remote GitHub `origin` (SSH) terpasang ke `Yeay-15/gilanglab-hosting` (repo kosong terkonfirmasi) — **push pertama menunggu public key `id_ed25519` didaftarkan pemilik ke GitHub** (lihat Session Log #26). |
| **Rujukan spesifikasi** | [`PRD.md`](./PRD.md) (Draft Final v1.0) |
| **Pemilik produk** | Gilang Akbar Hadikosyah |
| **Target rilis** | 2026-12 / awal 2027 |

**Aturan emas:** jika `HANDOFF.md` dan `PRD.md` bertentangan soal fakta teknis, `PRD.md` menang. Jika bertentangan soal *progres*, kondisi nyata repo/server menang, lalu perbaiki `HANDOFF.md`.

---

## 2. Ringkasan Proyek & Keputusan Terkunci

**Apa ini:** Mini-PaaS khusus Laravel. Klien memilih paket, menautkan repo Git (public/private), sistem auto-deploy ke container Docker terisolasi + 1 DB MariaDB terisolasi, klien kelola `.env`/log/domain dari dashboard ringkas ala cPanel. Target: project kuliah, portofolio, UMKM kecil. Tanpa SLA enterprise.

**Non-tujuan (jangan diusulkan):** mail server, DNS authoritative, FTP, SSH host untuk klien, runtime non-PHP di MVP, panel all-in-one.

### ADR (terkunci, jangan dibuka ulang tanpa persetujuan pemilik)

- [ ] ➜ semua poin di bawah **sudah diputuskan**; checklist ini adalah *aturan yang harus dipatuhi*, bukan progres.

- **ADR-01** Custom Laravel ringan. **JANGAN usulkan Coolify / Dokploy / CapRover** (overhead RAM terlalu besar).
- **ADR-02** **Tanpa Redis.** Queue, cache, session, atomic lock = driver `database` (MariaDB). Worker `concurrency=1`.
- **ADR-03** **1 `paas_shared_db`** (MariaDB 10.11) untuk semua tenant: DB + user unik per tenant dengan grant ketat. Bukan 1 container DB per klien.
- **ADR-04** **DILARANG mount `/var/run/docker.sock` ke `paas_portal`/`paas_worker`.** Wajib lewat `tecnativa/docker-socket-proxy` di `paas_docker_net`.
- **ADR-05** Firewall chain **`DOCKER-USER`**: blokir subnet tenant ke `192.168.1.0/24`, `100.64.0.0/10`, dan port host `22`, `3306`, `9000`, `9090`.
- **ADR-06** Subdomain **level-1** `{slug}.gilanglab.web.id` (bukan `*.app.…`) agar Cloudflare Universal SSL gratis berlaku tanpa ACM.
- **ADR-07** Input user (`slug`, `git_repo_url`, `git_branch`, `domain`) divalidasi **regex allowlist** + dieksekusi via **Symfony `Process` array argumen** (tanpa interpolasi shell). URL Git hanya `https://` atau `git@github.com:` / `git@gitlab.com:`; blokir `file://`, `ext::`, IP private/loopback (anti SSRF).
- **ADR-08** `--memory-swap` **= `--memory`** pada setiap container klien.
- **ADR-09** Dev parity: lokal **Podman / `podman-compose`** (Fedora 45), produksi **Docker Engine / `docker compose`**. Compose harus standar OCI/Compose v3, tanpa fitur khusus satu engine.
- **ADR-10** *(struktur repo, ditetapkan dari kenyataan repo 2026-12-19)* **Aplikasi portal Laravel berada di ROOT repo** (bukan subfolder `paas_portal/`). `compose.yaml` di root = stack **dev** portal; infra produksi memakai file terpisah `infra/compose.yaml`. Jangan campur keduanya.
- **ADR-11** *(keputusan pemilik 2026-12-20; menggantikan pernyataan basis image di PRD)* Image tenant dibangun dari **satu Dockerfile berparameter** `FROM serversideup/php:${PHP_VERSION}-fpm-nginx` untuk tag `:8.3` dan `:8.4`, **bukan** turunan `katiber-app:custom` (image itu hanya PHP 8.3). `www-data` diubah ke uid:gid `1000:1000` saat build (`docker-php-serversideup-set-id`).
- **ADR-12** *(keputusan pemilik 2026-12-20)* Image tenant **tanpa** LibreOffice, tesseract, dan poppler. Ekstensi tambahan: `gd exif intl bcmath` (bawaan base: `pdo_mysql mbstring opcache pcntl pdo_pgsql redis zip`).

### Stack terkunci

Laravel 12/13 (aktual di repo: `laravel/framework ^13.17`, `php ^8.3`) · Blade + Tailwind + DaisyUI + Alpine.js (tanpa SPA) · Caddy 2 Alpine (`auto_https off`, listen `:8088`, di belakang Cloudflare Tunnel) · MariaDB 10.11 · `tecnativa/docker-socket-proxy` · image tenant `gilanglab/laravel-tenant:8.3` & `:8.4` (basis `katiber-app:custom`).

---

## 3. Realitas Server & Inventaris Environment

### Dev vs Prod

| | **Dev (lokal)** | **Produksi** |
|---|---|---|
| Mesin | Lenovo LOQ 15IRX9 | Asus VivoBook 14 X441MA |
| Hostname | — | `hadikosyah-VivoBook-14-ASUS-Laptop-X441MAR-X441MA` |
| OS | Fedora Linux 45 | Linux Mint 22.3 (Zena), kernel `7.0.0-31-generic` |
| Container engine | Podman + `podman-compose` | Docker Engine `29.8.0` + Compose `v5.5.1` |
| Alamat | localhost | LAN `192.168.1.25` |

### Kondisi server produksi (baseline PRD; diverifikasi ulang 2026-12-19, lihat "Hasil audit" di bawah)

| Komponen | Kondisi | Kebijakan |
|---|---|---|
| RAM | `3,6 GiB` (`3,647 GiB` di Docker); tersisa `~3,1–3,2 GiB` setelah `open-webui` mati | Jangan overcommit |
| Swap | `/swapfile` `4,0 GiB` di HDD, prio `-1` | **Wajib zram** prioritas tinggi |
| Disk | `/dev/sda2` `916 GiB`, kosong `834 GiB` (HDD) | Bottleneck = **IOPS**, bukan kapasitas |
| `katiber_app` | `katiber-app:custom`, `0.0.0.0:8081->8080` (+ `[::]`), `153,6 MiB`, healthy, `mem=0` (tanpa limit), `restart=unless-stopped`. Compose (20 baris): `build: .`, bind mount `.:/var/www/html`, env `PHP_OPCACHE_ENABLE=1`, network `default` + eksternal `katiber_db_net` = `katiber-web_default` (milik stack `katiber_db`) | Port belum di-hardening, limit belum dipasang |
| `katiber_db` | `mariadb:10.11`, `127.0.0.1:3306`, `48,55 MiB` | Limit `256m`; **tenant dilarang mengakses** |
| `portainer` | `0.0.0.0:9000->9000`, `71,85 MiB` | Ubah ke `127.0.0.1:9000:9000`, matikan saat idle |
| `open-webui` | `Exited (137)` | Biarkan mati (`restart=no`) |
| Cockpit | `https://192.168.1.25:9090/` | LAN/Tailscale only; blokir dari network tenant & tunnel |
| Cloudflare Tunnel | `/etc/cloudflared/config.yml` (service `cloudflared`) | Tambah ingress ke `http://127.0.0.1:8088` |

**Layanan eksisting yang TIDAK boleh terganggu & TIDAK boleh terjangkau klien:** `katiber_app`, `katiber_db`, `portainer`, Cockpit `9090`. Uji regresi: `katiberlsmacut.my.id` harus tetap 200 OK.

### Hasil audit aktual VivoBook (2026-12-19 18:37 WIB, read-only)

Sumber: output terminal pengguna di `hadikosyah-VivoBook-14-ASUS-Laptop-X441MAR-X441MA`.

| Item | Hasil terukur | Status vs PRD |
|---|---|---|
| RAM (`free -h`) | total `3,6Gi`, used `827Mi`, free `908Mi`, buff/cache `2,3Gi`, **available `2,8Gi`** | **Lebih rendah** dari target `~3,1–3,2 GiB` |
| Swap | `/swapfile` `4G` (prio `-1`, used `170M`) + **`/dev/zram0` `1024M`, `zstd`, prio `100`** (aktif sejak 2026-12-19); total `5,0Gi` | zram terpasang; persistensi reboot belum diuji |
| Disk | `/dev/sda2` `916G`, used `36G`, avail `834G`, mount `/` (`/srv` ada di filesystem yang sama) | Sesuai |
| `katiber_app` | `katiber-app:custom`, `0.0.0.0:8081->8080` (+ `[::]`), `153,6 MiB`, healthy, `mem=0` (tanpa limit), `restart=unless-stopped` | Port belum di-hardening, limit belum dipasang |
| `katiber_db` | `mariadb:10.11`, `127.0.0.1:3306`, `48,59 MiB`, `mem=0`, `restart=unless-stopped` | Binding sudah benar; limit belum dipasang |
| `portainer` | `portainer/portainer-ce:latest` (tag tidak dipin), dibuat via `docker run`: bind `/var/run/docker.sock` + volume `portainer_data:/data`, hanya `9000/tcp` yang dipublish (`0.0.0.0:9000` + `[::]`), `cmd` default, **`restart=always`**, `71,85 MiB`, `mem=0`, network `bridge` | Port belum di-hardening; policy `always` bertentangan dengan "matikan saat idle" |
| `open-webui` | `Exited (137)` sekitar 1 jam sebelum audit, `restart=no`, `mem=0` | Sesuai (mati, tidak auto-restart) |
| Listener (`ss`) | `0.0.0.0:22`, `0.0.0.0:9000`, `0.0.0.0:8081`, `127.0.0.1:3306`, `*:9090` (Cockpit semua interface). **`:8088` belum ada** | Sesuai rencana; perlu hardening |
| `DOCKER-USER` | chain ada tapi **kosong** (`-N DOCKER-USER` saja, tanpa rule) | Isolasi tenant belum ada |
| Service | `cloudflared`, `tailscaled`, `docker` semua `active` | Sesuai |
| OS & kernel | Linux Mint 22.3 (Zena), kernel `7.0.0-31-generic` | Baru tercatat |
| Docker | Engine `29.8.0`, Compose `v5.5.1`; chain `FORWARD`: `DOCKER-USER` → `DOCKER-FORWARD` → `ts-forward` | Baru tercatat |
| iptables | `v1.8.10 (nf_tables)`; `INPUT` policy **`ACCEPT`** dengan satu rule (`-j ts-input`, Tailscale); `FORWARD` policy `DROP` | **Tidak ada firewall host** untuk lalu lintas container → host |
| ufw / firewalld | `sudo ufw status`: **`inactive`** (service `ufw` `active` tetapi firewall tidak enabled); `firewalld` `inactive` | Tidak ada firewall host aktif |
| Cara container dibuat | `katiber_app`: compose `/home/hadikosyah/docker/katiber/sistem-administrasi-organisasi/docker-compose.yaml`. `katiber_db`: **stack Portainer** (`/data/compose/1/docker-compose.yml`, path di dalam volume Portainer, bukan di host). `portainer`: **`docker run`** (tanpa label compose) | Tiga cara berbeda (lihat Bagian 7) |
| Docker network | `bridge`, `host`, `none`, `katiber-web_default`, `npm_default`, `sistem-administrasi-organisasi_default`, `source_default`, `traffic-controller_default`. Pemakaian: `katiber_app` → `katiber-web_default` + `sistem-administrasi-organisasi_default`; `katiber_db` → `katiber-web_default`; `portainer` → `bridge` (default). `npm_default`, `source_default`, `traffic-controller_default` tidak dipakai container mana pun (`docker ps -a` hanya 4 container) | `katiber_app` ↔ `katiber_db` lewat `katiber-web_default`, bukan lewat port host |
| zram | `systemd-zram-generator 1.1.2-3` terpasang; `/etc/systemd/zram-generator.conf`: `zram-size = 1024`, `compression-algorithm = zstd`, `swap-priority = 100`; unit `dev-zram0.swap` `active`; `zramctl` menunjukkan `/dev/zram0` `[SWAP]` | Sesuai rencana |
| Listener `:3000` | **tidak ada** | Ingress `ai.gilanglab.web.id` menunjuk ke port mati |
| Cloudflare Tunnel | config lokal (`/etc/cloudflared/config.yml`), ingress: `katiberlsmacut.my.id → http://localhost:8081`, `ai.gilanglab.web.id → http://localhost:3000`, fallback `http_status:404`. File kredensial tunnel ada di `~/.cloudflared/` | **Belum ada ingress ke `:8088` maupun wildcard** |
| `/srv/paas` | **belum ada**; `/srv` kosong, milik `root` | Belum dibuat |
| `katiberlsmacut.my.id` | `HTTP/2 200` | Baseline regresi OK |

**Selisih RAM:** `used` `827Mi` dikurangi jumlah `docker stats` tiga container (`~274,5 MiB`) menyisakan `~550 MiB` untuk OS + daemon (perkiraan kasar), lebih besar dari asumsi PRD `~450 MiB`. Anggaran tenant `~2,200 MiB` perlu dihitung ulang setelah zram dan hardening (lihat Bagian 7).

### Perubahan server sejak audit

- **2026-12-19, zram:** `systemd-zram-generator 1.1.2-3` terpasang; `/dev/zram0` `1024M` `zstd` prio `100`.
- **2026-12-19, `katiber_app`:** compose di `/home/hadikosyah/docker/katiber/sistem-administrasi-organisasi/docker-compose.yaml` diubah: `mem_limit: 384m` dan `ports: "127.0.0.1:8081:8080"`. Hasil `diff` terhadap backup hanya dua perubahan itu ditambah newline di akhir file. LAN langsung `192.168.1.25:8081` tidak lagi menjawab; jalur Cloudflare Tunnel tetap 200.

### Detail container (hasil `docker inspect` penuh, 2026-12-19)

- **`katiber_app`:** image `katiber-app:custom` berbasis `serversideup/php` varian `fpm-nginx` (label `v5.2.4`, PHP `8.3.37`), proses `s6` (`/init`), user `www-data`, nginx di `:8080` dengan webroot `/var/www/html/public`, healthcheck `/healthcheck` tiap 10 detik. Default env image: `PHP_FPM_PM_CONTROL=ondemand`, `PHP_FPM_PM_MAX_CHILDREN=20`, `PHP_MEMORY_LIMIT=256M`, `PHP_OPCACHE_MEMORY_CONSUMPTION=256`, `PHP_OPCACHE_VALIDATE_TIMESTAMPS=0`, `TRUSTED_PROXY=cloudflare`. `HostConfig`: `Memory=402653184`, `MemorySwap=805306368` (2× memori, jadi swap diizinkan), `Privileged=false`. IP `172.20.0.3` (`katiber-web_default`) dan `172.19.0.2` (`sistem-administrasi-organisasi_default`).
- **`katiber_db`:** stack Portainer project `katiber-web`, service `db`, `mariadb:10.11` (`10.11.19`), bind `/home/hadikosyah/docker/katiber/mariadb_data:/var/lib/mysql`, `127.0.0.1:3306`, `restart=unless-stopped`, `Memory=0`, IP `172.20.0.2`. Env: `MYSQL_DATABASE=katiber_db` dan `MYSQL_ROOT_PASSWORD` (**nilai tidak dicatat di sini**; terlihat lemah/placeholder, lihat Bagian 7). File stack di host: `/var/lib/docker/volumes/portainer_data/_data/compose/1/docker-compose.yml` (path `/data/compose/1/...` hanya ada di dalam container Portainer).
- **`Dockerfile` `katiber-app:custom` (11 baris):** `FROM serversideup/php:8.3-fpm-nginx`; `install-php-extensions gd exif`; `apt-get install` `mariadb-client libreoffice-writer libreoffice-calc libreoffice-impress poppler-utils tesseract-ocr tesseract-ocr-ind tesseract-ocr-eng fonts-liberation` (layer `~600 MB`); `USER www-data`. **Tidak ada `COPY` kode aplikasi** (kode masuk lewat bind mount). Ekstensi bawaan base: `mbstring opcache pcntl pdo_mysql pdo_pgsql redis zip`; `intl` dan `bcmath` tidak terdaftar di build (belum diverifikasi dengan `php -m`).
- **`portainer`:** `portainer/portainer-ce:latest` (dibuat 2026-09-18), `Cmd=null`, tanpa env tambahan, bind `docker.sock` + volume `portainer_data`, `restart=always`, IP `172.17.0.2` (`bridge`/`docker0`). Parameter ini cocok dengan perintah recreate di Next Action #1c.
- **Subnet terpakai (diketahui):** `172.17.0.0/16` (`docker0`), `172.19.0.0/16`, `172.20.0.0/16`. Subnet network bekas (`npm_default`, `source_default`, `traffic-controller_default`) belum dicek.

- **2026-12-19, `katiber_db`:** `docker update --memory 256m --memory-swap 512m katiber_db` (runtime, tanpa restart). Terverifikasi: `mem=268435456 swap=536870912`, `innodb_buffer_pool_size` = `128` MiB, pemakaian `54,94 MiB / 256 MiB`, `katiberlsmacut.my.id` 200. Dijadikan permanen di definisi stack Portainer (lihat butir berikutnya).

- **2026-12-19, `katiber_db` (permanen):** stack `katiber-web` di-update lewat Portainer; container di-recreate (ID `036fd25a6164` → `bb8b231a2565`) dan limit tetap `mem=268435456 swap=536870912`, `status=running`, `katiberlsmacut.my.id` 200.
- **2026-12-19, `portainer`:** di-recreate dengan `-p 127.0.0.1:9000:9000 --restart=no`, mount `docker.sock` + volume `portainer_data` (ID baru `99fc7c292619`). Terverifikasi: `ss` hanya `127.0.0.1:9000`, `restart=no`, `katiberlsmacut.my.id` 200. Akses lewat SSH tunnel.

- **2026-12-19, uji reboot lulus.** Setelah boot: `swapon` menampilkan `/dev/zram0` prio `100` + `/swapfile` prio `-1`; `katiber_db` dan `katiber_app` naik sendiri (`Up 24 s`, `healthy`) dengan `mem=268435456`/`402653184` dan `127.0.0.1:3306`/`127.0.0.1:8081`; `portainer` tidak naik (`restart=no`, tidak ada listener `:9000`); `cloudflared`, `tailscaled`, `docker` `active`; `katiberlsmacut.my.id` 200. `ss` menunjukkan `0.0.0.0:22` dan `*:9090` (Cockpit) masih terbuka di semua interface (ditangani Fase 0b).

- **2026-12-20, stack infra dipasang di VivoBook** (`/srv/paas/infra`, `.env` `chmod 600`, `PAAS_DB_DATA=/srv/paas/mariadb`, `DOCKER_SOCKET=/var/run/docker.sock`): image `tecnativa/docker-socket-proxy:latest` dan `caddy:2-alpine` diunduh (MariaDB `10.11` sudah ada lokal); network `paas_ctrl`, `paas_docker_net`, `paas_db_net` dan volume `paas_caddy_config`, `paas_caddy_data` dibuat; `paas_caddy`, `paas_docker_proxy`, `paas_shared_db` `Up` (health awal `starting`). Pra-cek: tidak ada route `10.77.*`, port `8088` bebas, **`net.bridge.bridge-nf-call-iptables` tidak ada (`br_netfilter` belum dimuat)**. Pengukuran segera setelah start: `free -h` used `972Mi`, available `2,7Gi`; `docker stats`: `paas_caddy` `9,98 MiB`/96, `paas_docker_proxy` `17,25 MiB`/64, `paas_shared_db` `93,82 MiB`/256, `katiber_db` `140,7 MiB`/256, `katiber_app` `165,7 MiB`/384. `katiberlsmacut.my.id` 200.

- **2026-12-20, firewall tenant dipasang manual di VivoBook (belum via systemd):** `sudo modprobe br_netfilter` (`bridge-nf-call-iptables = 1`, `katiber_app → katiber_db:3306` OK, `katiberlsmacut.my.id` 200), `/etc/modules-load.d/br_netfilter.conf` dibuat, `paas-firewall.sh up` dijalankan. Rule aktif: `DOCKER-USER → PAAS-FWD` (DNS ke `1.1.1.1`/`8.8.8.8`; DROP dari `10.77.128.0/17` ke `192.168.1.0/24`, `100.64.0.0/10`, `172.16.0.0/12`, `10.77.0.0/17`, `169.254.0.0/16`; `10.77.2.0/24 → 10.77.2.2:3306` lolos, sisanya di `10.77.2.0/24` DROP) dan `INPUT → PAAS-IN` (DROP dari `10.77.128.0/17` dan `10.77.2.0/24`). `test-isolation.sh`: lulus untuk host `:22`/`:9090`, gateway bridge, gateway LAN, Tailscale `:22`, `katiber_db`, Caddy Admin API, socket proxy, satu network tenant, DB `:3306`, DNS, internet; **gagal** untuk tenant↔tenant (sysctl `0` saat uji).

- **2026-12-20, `paas-firewall.service` dipasang di VivoBook:** `/etc/systemd/system/paas-firewall.service` (`enabled`, `active`); `sysctl net.bridge.bridge-nf-call-iptables = 1` dan `br_netfilter` di `/etc/modules-load.d/br_netfilter.conf`. `test-isolation.sh` setelah sysctl `1`: **13 lulus, 0 gagal**.

- **2026-12-20, uji reboot kedua lulus (`uptime` 4 menit):** `paas-firewall`, `docker`, `cloudflared`, `tailscaled` `active`; `bridge-nf-call-iptables = 1` otomatis (via `modules-load.d`); `DOCKER-USER → PAAS-FWD` dan `INPUT → PAAS-IN` (sebelum `ts-input`) ada; `paas_caddy` (`healthy`), `paas_docker_proxy`, `paas_shared_db` (`healthy`), `katiber_db`, `katiber_app` (`healthy`) naik sendiri, `portainer` tidak naik; `/dev/zram0` prio `100`; `healthz` `ok`; `katiberlsmacut.my.id` 200; `test-isolation.sh` **13 lulus, 0 gagal**.

### Anggaran RAM (total `~3,735 MiB`)

| Lapisan | Estimasi | Limit |
|---|---|---|
| OS Host + daemon | `~450 MiB` | — |
| `katiber_app` + `katiber_db` | `~203 MiB` | `384` + `256 MiB` |
| `portainer` | `0` (idle) | `128 MiB` bila nyala |
| Caddy | `~40 MiB` | `96 MiB` |
| Docker Socket Proxy | `~20 MiB` | `64 MiB` |
| Portal Laravel + worker (1 proc) | `~140 MiB` | `320 MiB` |
| `paas_shared_db` (`buffer_pool=64M`) | `~80 MiB` | `256 MiB` |
| Headroom OS / page cache | `~500 MiB` | — |
| **Kapasitas bersih tenant** | **`~2,200 MiB`** | aman 4–6 project aktif |

### Paket (ringkas)

| | Starter | Standard | Pro |
|---|---|---|---|
| RAM / CPU | `256 MB` / `0.5` | `384 MB` / `0.75` | `512 MB` / `1.0` |
| Disk | `2 GB` | `5 GB` | `10 GB` |
| `pm.max_children` (`ondemand`) | `3` | `4` | `5` |
| Custom domain | tidak | 1 | hingga 2 |
| Backup R2 | mingguan DB | harian DB | harian DB + storage |
| Slot aman server | maks 6 | maks 5 | maks 4 |

Fase 1: harga hanya katalog, aktivasi manual oleh admin. Payment gateway di Fase 3.

### Topologi jaringan (ringkas)

- `Internet → Cloudflare → cloudflared → 127.0.0.1:8088 → paas_caddy`
- Caddy → `paas_portal` (panel) dan `tenant_{id}_app:8080` via `tenant_{id}_net`.
- Kontrol internal (tidak terjangkau tenant): `paas_ctrl` (→ `caddy:2019`), `paas_docker_net` (→ `docker_socket_proxy:2375`), `paas_db_net` (`internal: true`, → `paas_shared_db`).
- Volume tenant: `/srv/paas/tenants/{id}/{current,shared,releases}`; log deploy: `/srv/paas/logs/deploys/{deployment_id}.log`; backup lokal sementara: `/srv/paas/backups`.

### Rencana alamat jaringan PaaS (Fase 0b, usulan)

Seluruh PaaS memakai blok `10.77.0.0/16`: tidak tumpang tindih dengan `172.17–172.21` (Docker), `192.168.1.0/24` (LAN), `100.64.0.0/10` (Tailscale), dan default Podman `10.88.0.0/16`. Verifikasi sebelum dipasang: `ip route | grep 10.77` harus kosong.

| Network | Subnet | Isi | Catatan |
|---|---|---|---|
| `paas_ctrl` | `10.77.0.0/24` | Caddy `10.77.0.2`, portal (Fase 1) | non-internal (Caddy mempublikasikan `127.0.0.1:8088`); Admin API Caddy hanya di `10.77.0.2:2019` |
| `paas_docker_net` | `10.77.1.0/24` | `docker_socket_proxy`, portal, worker | `internal: true` |
| `paas_db_net` | `10.77.2.0/24` | `paas_shared_db` `10.77.2.2`, portal, tenant | `internal: true`; antar-peserta diblokir firewall kecuali menuju `10.77.2.2:3306` |
| `tenant_{id}_net` | `10.77.128.0/17` (pool; `/28` per tenant) | app tenant + Caddy | subnet **eksplisit** saat portal membuat network; portal wajib melacak alokasi agar tidak tumpang tindih |

---

## 4. Inventaris File/Struktur Repo Saat Ini

Sumber: output terminal pengguna (`git status`, `ls -la`, `cat compose.yaml`, `grep composer.json`), 2026-12-19. Git: branch `main`, **3 commit**: `7839c1b` (init skeleton + PRD + HANDOFF, 63 file), `5e974d0` (sync HANDOFF), `eb89109` (MariaDB dev → 10.11 + kunci platform PHP 8.3.0). Working tree bersih setelah commit terakhir.

```
./
├── PRD.md  HANDOFF.md  README.md  AGENTS.md  CLAUDE.md
├── compose.yaml                  # compose DEV bawaan (rincian di bawah), BUKAN infra produksi
├── composer.json / composer.lock # laravel/framework ^13.17, php ^8.3, config.platform.php = 8.3.0
├── package.json / package-lock.json / vite.config.js / .npmrc
├── artisan  phpunit.xml  .editorconfig  .gitattributes  .gitignore  .env.example
├── app/            Http/Controllers/Controller.php, Models/{User,Plan,Subscription,Project,ProjectDomain,Deployment,Backup,AuditLog}.php, Providers/AppServiceProvider.php
├── bootstrap/      app.php, providers.php
├── config/         app, auth, cache, database, filesystems, logging, mail, queue, services, session
├── database/       migrations: users(+role/status), cache, jobs + plans, subscriptions, projects, project_domains, deployments, backups, audit_logs (sesi #25) · factories/UserFactory · seeders/DatabaseSeeder+PlanSeeder
├── public/         index.php, .htaccess, favicon.ico, robots.txt
├── resources/      css/app.css, js/app.js, views/welcome.blade.php
├── routes/         web.php, console.php
├── storage/        hanya placeholder .gitignore
├── tests/          TestCase, Feature/ExampleTest, Unit/ExampleTest, Feature/CreatePlanTableTest, Feature/ProjectConstraintsTest (sesi #25)
├── infra/          compose.yaml + compose.dev.yaml, caddy/Caddyfile, mariadb/paas.cnf, firewall/ (ter-commit `1bb9cbb`)
└── images/tenant/  Dockerfile, build.sh, test-image.sh (ter-commit bersama HANDOFF sesi #23)
```

**Ada di disk tapi tidak ter-track (di-ignore):** `.env`, `vendor/`, `node_modules/`.

**`compose.yaml` (dev, root):** `app` (`localhost/laravel-php83:latest`, `php artisan serve` port `8083:8000`, bind mount `.:/var/www/html:z`), `vite` (`node:22-alpine`, `5173`), `db` (`mariadb:10.11`, root/root, port `3308:3306`, volume `db_data`).

**`AGENTS.md` / `CLAUDE.md`:** identik (1.446 byte), berisi panduan setup Laravel Boost. Belum ada keputusan memasang Boost; belum terverifikasi apakah `laravel/boost` ada di `composer.json`.

**Belum ada:** model/migrasi domain (`plans`, `subscriptions`, `projects`, dst.), auth UI & role, `app/Services/*`, `docs/`, CI. (`infra/` dan `images/tenant/` sudah ter-commit.)

**Terverifikasi (2026-12-19):** image lokal `localhost/laravel-php83:latest` ada (PHP `8.3.38`); `composer check-platform-reqs` sukses semua; `composer validate` valid; `php artisan test` = 2 test lulus (`Tests\Unit\ExampleTest`, `Tests\Feature\ExampleTest`, keluaran bergaya Pest). Diff `composer.lock` di `eb89109` hanya `content-hash` dan `platform-overrides` (tidak ada paket berubah versi).

**Belum terverifikasi:** isi `package.json` (Tailwind/DaisyUI/Alpine belum tentu terpasang), isi `.env`, apakah Pint terpasang, apakah stack dev `podman-compose up` (termasuk `mariadb:10.11` pada volume `db_data` lama) berjalan normal.

**Lingkungan lokal:** PHP CLI host `8.5.13` (hanya untuk tooling); validasi dan test dijalankan di container PHP 8.3 sesuai target. Platform Composer dikunci ke `8.3.0`.

**Struktur target (sisa yang belum ada; `infra/` dan `images/tenant/` sudah ada, lihat inventaris di atas):**

```
docs/             # panduan klien (TrustProxies, dll.)
app/Services/     # Docker, Caddy, Database, Deploy, Domain, Backup (lihat PRD bag. 9)
```

---

## 5. Status Progres Per Fase

Semua `[ ]`: tidak ada bukti di repo bahwa item apa pun selesai. Item server Fase 0 harus **diverifikasi langsung di VivoBook** sebelum dicentang.

### Fase 0 — Hardening & Optimasi Server (VivoBook)
- [x] `open-webui` `restart=no` dan mati *(terverifikasi 2026-12-19: `restart=no`, `Exited (137)`)*
- [x] zram aktif (1–2 GiB, `zstd`, prio `100` > `/swapfile` `-1`) *(terverifikasi 2026-12-19: `/dev/zram0` `1024M`, `zstd`, prio `100`, swap total `5,0Gi`; persistensi setelah reboot terverifikasi 2026-12-19: `/dev/zram0` prio `100` aktif setelah boot)*
- [x] `katiber_app` → `127.0.0.1:8081:8080` + limit `384m` *(terverifikasi 2026-12-19: `docker ps` menampilkan `127.0.0.1:8081->8080/tcp`, `Memory` = `402653184`, status `healthy`, `http://127.0.0.1:8081` dan `https://katiberlsmacut.my.id` = 200)*
- [x] `katiber_db` limit `256m` aktif di runtime *(terverifikasi 2026-12-19 lewat `docker update`: `mem=268435456 swap=536870912`)*
- [x] `katiber_db` limit `256m` permanen di definisi stack Portainer *(terverifikasi 2026-12-19: container di-recreate, limit `268435456`/`536870912` tetap)*
- [x] `portainer` → `127.0.0.1:9000:9000`, `restart=no` *(terverifikasi 2026-12-19: `ss` hanya `127.0.0.1:9000`, `restart=no`)*
- [x] Rule `DOCKER-USER` + `INPUT` pemblokir tenant → LAN/Tailscale/port host *(terverifikasi 2026-12-20 di VivoBook: `paas-firewall.service` `enabled`/`active`; `PAAS-FWD`/`PAAS-IN` terpasang, `INPUT` memanggil `PAAS-IN` sebelum `ts-input`; `test-isolation.sh` 13 lulus/0 gagal; `katiberlsmacut.my.id` 200; persistensi setelah reboot terverifikasi 2026-12-20: rule, sysctl `1`, dan service bertahan)*
- [x] `/srv/paas/infra/compose.yaml` (`caddy`, `docker_socket_proxy`, `paas_shared_db`) *(terverifikasi 2026-12-20: LOQ/Podman dan VivoBook/Docker; `paas_caddy`/`paas_shared_db` `healthy`, IP statis, proxy 403/200 sesuai, Admin API Caddy terjangkau, `paas_portal` bisa login, `root` jarak jauh ditolak)*
- [x] image `gilanglab/laravel-tenant:8.3` & `8.4` *(Fase 0c SELESAI 2026-12-23: ter-build di LOQ, ter-transfer dan lulus `test-image.sh` 13/13 per tag di Docker VivoBook — `healthy`, PHP sesuai tag, ekstensi lengkap, uid:gid `1000:1000`, FPM `ondemand`/`max_children=3`/`process_idle_timeout=10`, web uid `1000`, `memory_limit=128M`, opcache aktif, `Memory=MemorySwap=256m`, `PidsLimit=100`, `NanoCpus=500000000`, `no-new-privileges`, tmpfs `/run`; memori idle `34,37 MiB`/`26,1 MiB`; `katiberlsmacut.my.id` tetap 200)* *(riwayat: Fase 0c; lihat Next Actions)* *(draft `images/tenant/` diserahkan 2026-12-20 (`images-tenant.zip`); belum dibangun/diuji)* *(LOQ/Podman 2026-12-20: build sukses, `8.3` `623 MB` dan `8.4` `626 MB`, `set-id` uid/gid `1000:1000` terkonfirmasi di log build; uji container gagal karena container langsung berhenti; diagnosis berlangsung)* *(diagnosis 2026-12-22: image sehat tanpa opsi; penyebab berhenti = `--security-opt=no-new-privileges`, lihat Bagian 7)* *(LOQ/Podman 2026-12-22 lanjutan: perbaikan terbukti — `ENV S6_YES_I_WANT_A_WORLD_WRITABLE_RUN_BECAUSE_KUBERNETES=1` di Dockerfile + tmpfs `/run` `mode=1777` sebagai kontrak runtime; rebuild `:8.3`/`:8.4` dan `test-image.sh` **10 lulus/0 gagal** untuk keduanya (`healthy`, PHP sesuai tag, ekstensi lengkap, uid:gid `1000:1000`, FPM `ondemand`/`max_children=3`, `process_idle_timeout=10`, `memory_limit=128M`, opcache aktif; memori idle `34,66 MiB`/`35,81 MiB`). Belum teruji di Docker VivoBook: asersi limit dilewati di Podman. Checkbox tetap `[ ]` sampai transfer + uji Docker lulus.)*
- **DoD:** `free -h` available `~3,1 GiB`; `katiberlsmacut.my.id` 200 OK; container dummy gagal ping/curl ke `192.168.1.25:9090` & `127.0.0.1:3306`.
- **Ukur saat ini:** (a) setelah hardening: used `894Mi`, available `2,8Gi`; (b) `~30 detik` setelah reboot (cache dingin): used `738Mi`, available `2,9Gi`, swap `0B`; (c) sesudah stack infra dinyalakan (2026-12-20): used `972Mi`, **available `2,7Gi`**. Target available `~3,1 GiB` **belum tercapai**; dengan `paas_caddy`, `paas_docker_proxy`, `paas_shared_db` menyala, kisaran realistis `2,7–2,9Gi`. Perlu keputusan pemilik tentang DoD (lihat "Keputusan yang menunggu pemilik") dan pengukuran ulang setelah beberapa jam. (d) `4 menit` setelah reboot kedua dengan lima container menyala: used `907Mi`, **available `2,8Gi`**, swap `0B`.

### Fase 1 — MVP Portal & Deploy Manual (Dev LOQ → Deploy VivoBook)
- [x] Skeleton Laravel 13 ter-commit di root repo (ADR-10)
- [x] Auth, role admin/client, migrasi domain & seeder `plans` *(selesai sesi #25–#26: migrasi domain + `PlanSeeder`; auth Laravel Breeze (Blade) — register memaksa `role=client`, middleware `EnsureRole` alias `role` di `bootstrap/app.php`, grup `admin/*` khusus admin (client 403, guest redirect login), admin pertama dibuat manual via tinker; frontend Tailwind v4 + DaisyUI 5 + Alpine via Vite; `trustProxies(at:'*')` untuk Caddy/cloudflared. Bukti: `php artisan test` 34 lulus termasuk `RoleMiddlewareTest` + test bawaan Breeze, `npm run build` sukses, Pint bersih.)*
- [x] Alur langganan manual + indikator slot RAM *(selesai sesi #27: client lihat katalog plan aktif di `/plans` dan request → `pending`; keputusan: satu user hanya boleh satu subscription `pending`/`active` dalam satu waktu. Admin approve (aktif +1 bulan, `started_at`/`expires_at`), suspend, extend (+1 bulan dari expiry/now), toggle plan aktif/nonaktif di grup `admin`. Indikator slot RAM di halaman admin subscriptions (`Subscription::allocatedRamMb()` vs budget `config/paas.php ram_budget_mb`, default 2,200 MiB dari HANDOFF bag. 3; override env `PAAS_RAM_BUDGET_MB`); approve ditolak bila plan tidak muat budget — pagar slot satu-satunya saat ini. Bukti: `SubscriptionFlowTest` 7 test hijau, total suite 41 lulus, Pint bersih, `npm run build` sukses.)*
- [x] CRUD project + validasi slug + auto-provision DB + editor `.env` terenkripsi *(selesai sesi #28, opsi 1 pemilik: akun khusus `paas_provisioner` (koneksi `provisioner` di `config/database.php`, kredensial hanya env `DB_PROVISIONER_*`) — bukan root, bukan `paas_portal`. `TenantDatabaseProvisioner` membuat/menghapus DB `tenant_{id}_{rand4}` + user `u_{id}_{rand4}` (password 24 char alfanumerik, cast `encrypted`). Validasi slug allowlist + reserved PRD, URL Git allowlist github/gitlab saja (`App\Rules\GitRepoUrl`, blokir `file://`/`ext::`/IP/host lain), branch allowlist. Project hanya dari subscription `active` dan menghormati kuota `max_projects`. `.env` tersimpan `env_encrypted`; kunci `APP_URL`/`DB_*` terkunci dan selalu ditimpa nilai sistem (`TenantEnvFactory`). Bukti: suite **48 lulus** termasuk `ProjectProvisioningTest` (provisioner di-mock) dan **`TenantProvisionerIntegrationTest` sungguhan ke MariaDB dev** (user tenant bisa login & menulis ke DB-nya, drop membersihkan); Pint bersih, build sukses. Akun provisioner produksi di `paas_shared_db` dibuat manual saat Stage 1I — SQL persis di Session Log #28.)*
- [ ] Queue worker `deploys` (serial): clone public → composer → symlink atomik → spawn container → route Caddy
- [ ] Dashboard dasar: status, RAM/CPU, log deploy (polling), Restart/Stop/Deploy
- **DoD:** 1 repo GitHub public ter-deploy di `{slug}.gilanglab.web.id`, container `256m`, terisolasi dari `katiber_db`.

### Fase 2 — Git Private, Webhook, Custom Domain, Rollback
- [ ] Generator SSH deploy key `ed25519`
- [ ] Webhook `POST /webhooks/github/{project:slug}` (`X-Hub-Signature-256`)
- [ ] Verifikasi TXT + custom domain (CNAME + opsional Cloudflare for SaaS)
- [ ] Fallback builder Node (`node:22-alpine`, `nice`/`ionice`, `512m`)
- [ ] Rollback 1-klik + tail `laravel.log` + tracking disk harian
- **DoD:** push ke repo private auto-deploy; custom domain HTTPS; rollback `< 15 detik`.

### Fase 3 — Operasional & Komersialisasi Ringan
- [ ] Backup harian ke Cloudflare R2 + notifikasi Telegram
- [ ] File Manager on-demand (idle 15 menit) + export dump DB
- [ ] Payment gateway (Midtrans/Tripay/Mayar) + auto-suspend
- [ ] Monitoring admin terpadu
- **DoD:** backup terunggah ke R2 + uji restore sukses; langganan expired → container suspend + halaman *Suspended*.

---

## 6. Daftar Tugas Berikutnya (Exact Next Actions)

*(Selesai: init repo `7839c1b`; validasi PHP 8.3 + MariaDB dev `eb89109`; audit baseline VivoBook; zram aktif; hardening container eksisting (`katiber_app`, `katiber_db`, `portainer`); uji reboot pertama lulus (2026-12-19); Fase 0b: stack infra + firewall tenant teruji di LOQ dan VivoBook, uji reboot kedua lulus (2026-12-20); Fase 0c: image tenant `:8.3`/`:8.4` ter-commit (`8441e85`), ter-transfer dan lulus uji Docker di VivoBook (2026-12-23); Fase 1a: migrasi domain PRD bag. 7 + model + `PlanSeeder` + test (sesi #25); Stage 1B: auth Breeze + role + frontend (sesi #26).)*

1. **Stage 1G (di LOQ): pipeline deploy (PRD bag. 6.3) — bagian terbesar Fase 1.**
   Lokasi: `app/Jobs/DeployProjectJob.php`, `app/Services/Deploy/GitDeployService.php`, `infra/portal/Dockerfile` (portal butuh `git`+`openssh-client`), tombol Deploy di dashboard project. Job di queue `deploys` (`tries=1`, `timeout=600`, lock atomik per project via cache database): buat `releases/{timestamp}` → `git clone --depth 1 --branch` (semua command via Symfony `Process` array args, ADR-07; Fase 1 hanya repo public https) → validasi `artisan`+`composer.json` → symlink `shared/.env` & `shared/storage` → composer install di **builder container ephemeral lewat proxy** (bukan jalur tenant di `DockerProxyClient` — perlu method create non-tenant tervalidasi terpisah di client itu, jangan longgarkan validator tenant) dengan `nice -n 19 ionice -c3` → lewati build Node bila `public/build/manifest.json` ada (fallback Node = Fase 2) → `migrate --force` opsional + `config:cache route:cache view:cache storage:link` di builder → switch symlink `current` atomik → recreate container tenant via `buildTenantSpec` + route via `CaddyRouteManager` → **health check lewat Caddy** (`Host:` header). Semua output disimpan ke `/srv/paas/logs/deploys/{deployment_id}.log`; gagal = rollback symlink `current` + status `failed`; sukses = simpan maks. `current` + 2 rilis lama. Folder host dari `config/paas.php tenant_root`.
   **Selesai bila (DoD Fase 1):** 1 repo GitHub public ter-deploy ke `{slug}.gilanglab.web.id` dengan container 256m, terisolasi dari `katiber_db` (uji dummy gagal ke host), log deploy tersimpan, test pipeline hijau.

2. **Dokumentasikan konfigurasi server ke repo.**
   Lokasi: `infra/server-notes/`. Isi: compose final `katiber_app`, definisi stack `katiber-web` (password disamarkan), perintah `docker run` `portainer`, `/etc/systemd/zram-generator.conf`, `/etc/cloudflared/config.yml` (tanpa kredensial).
   **Selesai bila:** file ter-commit dan `grep -rniE 'password|secret|token' infra/server-notes` hanya menemukan placeholder.

3. **Perbaikan kecil infra.**
   Lokasi: `infra/`. (a) `paas-firewall.sh up` dan `test-isolation.sh` mencetak peringatan bila `net.bridge.bridge-nf-call-iptables` bukan `1`; (b) pin `tecnativa/docker-socket-proxy` ke versi/digest yang lulus uji (`docker image inspect` di VivoBook); (c) hapus `/tmp/paas-infra` di VivoBook.
   **Selesai bila:** perubahan ter-commit, skrip diuji ulang (13 lulus/0 gagal), dan `docker compose config` memakai tag/digest yang dipin.

4. **Siapkan ingress Cloudflare Tunnel untuk Caddy (sebelum deploy pertama Fase 1).**
   Lokasi: VivoBook `/etc/cloudflared/config.yml` dan dashboard Cloudflare (DNS). Cadangkan config dulu. Tambah ingress `- hostname: "*.gilanglab.web.id"` → `service: http://127.0.0.1:8088` **setelah** entri `ai.gilanglab.web.id` (nasib entri usang itu ada di "Keputusan yang menunggu pemilik") dan **sebelum** `http_status:404`; buat DNS wildcard `*.gilanglab.web.id` (CNAME ke `<tunnel-id>.cfargotunnel.com`, proxied) bila belum ada. Validasi: `cloudflared tunnel ingress validate`, lalu `sudo systemctl restart cloudflared`.
   **Selesai bila:** `curl -sI https://uji.gilanglab.web.id` dijawab Caddy (`404` "route belum dikonfigurasi", bukan error Cloudflare 502/1033), `katiberlsmacut.my.id` tetap 200 dan hostname lain tidak terpengaruh.

---

## 7. Keamanan & Gotchas Kritis

- **Command Injection:** semua panggilan `git`/`docker`/`mysqldump`/`composer` memakai `Symfony\Component\Process\Process` dengan **array argumen**. Tidak ada `shell_exec`, backtick, atau string yang diinterpolasi (ADR-07).
- **SSRF URL Git:** allowlist skema; tolak `file://`, `ext::`, host IP private/loopback/link-local; resolve DNS lalu cek ulang IP hasil resolve sebelum clone.
- **Deploy key SSH:** file sementara permission `0600`, **dihapus segera** setelah clone; private key tersimpan terenkripsi `APP_KEY`.
- **Webhook:** verifikasi `X-Hub-Signature-256` dengan `hash_equals`; filter event `push` + branch; balas `202` lalu enqueue.
- **`DOCKER-USER` chain** (ADR-05): rule harus **persisten setelah reboot** dan di-uji dengan container dummy; Docker me-reset chain lain, tapi `DOCKER-USER` aman untuk rule kustom.
- **Cloudflare Universal SSL:** hanya cakup apex + wildcard **level-1**. Jangan pernah membuat hostname level-2 (ADR-06).
- **Custom domain:** daftarkan ke Caddy **hanya setelah** status `active` (anti domain-hijacking).
- **PHP-FPM `pm = ondemand`** di semua tenant; jangan ganti ke `dynamic`/`static`.
- **HDD:** **jangan jalankan `npm run build` / `composer install` paralel.** Queue worker serial `concurrency=1`, bungkus build dengan `nice -n 19 ionice -c3`. Preferensi utama: pakai `public/build/manifest.json` dari repo, lewati build Node.
- **Disk usage:** hitung `du -sb` via cron per 15 menit, bukan per page load.
- **Swap:** tanpa zram, tekanan memori akan thrashing ke `/swapfile` di HDD. Jangan nyalakan lagi `open-webui` sebelum RAM ditambah.
- **Port binding:** tidak ada service internal yang boleh bind `0.0.0.0` (kecuali yang memang dirancang demikian).

### Catatan risiko & ambiguitas PRD (belum ada keputusan, jangan diubah diam-diam)

- **Izin Docker Socket Proxy:** `POST=1` + `CONTAINERS=1` memungkinkan pembuatan container dengan bind mount/`Privileged` karena proxy tidak memfilter isi body. Mitigasi harus ada di `DockerProxyClient` (hanya membuat container dari template yang divalidasi: tanpa `Privileged`, `HostConfig.Binds` allowlist `/srv/paas/tenants/{id}/…`, `no-new-privileges`). Konfirmasi ke pemilik saat Fase 1.
- **`paas_db_net` "ICC=false" (diselesaikan secara implementasi, draft Fase 0b):** `enable_icc=false` pada bridge memblokir tenant → DB juga. Maksud PRD ("akses hanya DB") dipenuhi lewat firewall: `paas_db_net` `internal: true`, DB di IP statis `10.77.2.2`, dan di `PAAS-FWD` hanya `10.77.2.0/24 → 10.77.2.2:3306` yang lolos, sisanya antar-peserta di-DROP. Isolasi level data tetap lewat grant per-tenant (user + DB unik). Tanpa rule ini, tenant bisa memanggil port tenant lain (mis. 8080/FastCGI) lewat `paas_db_net`. Butuh `br_netfilter` aktif agar lalu lintas satu-bridge melewati iptables; **wajib diverifikasi** (`test-isolation.sh`).
- **Penamaan:** `paas_worker` dan `paas_portal` disebut sebagai container terpisah di topologi; konfirmasi apakah satu image dengan dua command.
- **Basis image tenant (SELESAI 2026-12-20):** diputuskan pemilik sebagai ADR-11 dan ADR-12; lihat Bagian 2.

### Gotchas dari audit server (2026-12-19)

- **`DOCKER-USER` tidak menjangkau lalu lintas container → host.** Chain itu hanya memfilter paket yang di-*forward* (container → LAN/Tailscale/internet). Akses container ke layanan di host sendiri (via IP gateway bridge, mis. `172.x.0.1:22` atau `:9090`) melewati chain `INPUT`. Karena `22`, `9090`, dan (saat ini) `8081`/`9000` mendengarkan di semua interface, ADR-05 perlu diimplementasikan dengan **`DOCKER-USER` + rule `INPUT` pada interface bridge Docker**, di samping men-*bind* layanan ke `127.0.0.1`. Isi ADR-05 tidak diubah; ini detail implementasi.
- **Cockpit `*:9090` mendengarkan di semua interface.** Bukan lewat tunnel (config `cloudflared` tidak mengeksposnya), tetapi masih terjangkau dari jaringan Docker sampai rule `INPUT` dipasang.
- **Portainer `restart=always`:** akan hidup lagi setelah reboot meski dimatikan manual (`71,85 MiB`). Ubah `restart` sebelum menganggapnya "dimatikan saat idle".
- **Selisih RAM:** available `2,8 GiB` vs target PRD `~3,1–3,2 GiB`; OS + daemon terukur `~550 MiB` (PRD `450`). Hitung ulang anggaran tenant `~2,200 MiB` setelah zram + portainer mati; jangan menjanjikan 4–6 slot sebelum angkanya diukur. Keputusan menurunkan DoD ada di pemilik.
- **`open-webui` baru saja keluar `137` (~1 jam sebelum audit).** `137` = `SIGKILL`; penyebab (OOM-killer atau dimatikan manual) belum dipastikan. Jangan dinyalakan lagi sebelum RAM bertambah.
- **Ingress `ai.gilanglab.web.id → localhost:3000` sudah usang** (open-webui mati; `ss` mengonfirmasi tidak ada listener di `:3000`). Tidak ada di PRD; saat ini hampir pasti menghasilkan error gateway. Jangan dihapus tanpa persetujuan pemilik. Saat menambah ingress wildcard `*.gilanglab.web.id → http://127.0.0.1:8088`, letakkan **setelah** hostname spesifik (`katiberlsmacut.my.id`, `ai.…`) dan **sebelum** `http_status:404`; cloudflared memakai aturan pertama yang cocok. Wildcard DNS `*.gilanglab.web.id` (CNAME ke tunnel) juga perlu dibuat di Cloudflare; record spesifik `ai.` tetap diutamakan.
- **Tidak ada firewall host untuk container → host.** `INPUT` policy `ACCEPT` dengan hanya `ts-input`. ufw **inactive** (terverifikasi). Jangan mengaktifkan ufw untuk proyek ini (risiko mengunci SSH dan tidak mengatur lalu lintas Docker); rule ditulis lewat systemd unit sendiri. Backend `iptables` adalah `nf_tables`; rule harus persisten lewat systemd unit dan diuji setelah reboot.
- **Subnet tenant harus dari pool khusus.** `katiber_app` dan `katiber_db` berkomunikasi lewat `katiber-web_default`; `portainer` memakai `bridge` default (`docker0`). Tiga network lain (`npm_default`, `source_default`, `traffic-controller_default`) tidak dipakai container mana pun dan boleh dibersihkan setelah persetujuan pemilik. Rule firewall wajib dibatasi ke pool tenant (`ipam` subnet tetap), jangan ke seluruh `br-+`/`docker0`, agar `katiber_*` dan `portainer` tidak terputus.
- **Tiga container eksisting dikelola dengan tiga cara.** `katiber_app` lewat compose di host, `katiber_db` lewat stack Portainer (file compose ada di dalam volume Portainer), `portainer` lewat `docker run`. Ubah masing-masing lewat jalurnya sendiri; `docker update` bersifat sementara untuk stack/compose dan akan hilang saat redeploy. Portainer harus menyala saat mengedit stack `katiber_db`, jadi urutkan pekerjaan #2 dengan sadar.
- **zram (terpasang):** `systemd-zram-generator`, config di `/etc/systemd/zram-generator.conf`. Mengukur `swapon`/`free` tepat setelah `systemctl start systemd-zram-setup@zram0.service` bisa mendahului aktivasi swap (unit `dev-zram0.swap`): tunggu beberapa detik atau cek `systemctl is-active dev-zram0.swap`. Rollback: `sudo systemctl stop systemd-zram-setup@zram0.service; sudo swapoff /dev/zram0; sudo rm /etc/systemd/zram-generator.conf; sudo apt remove systemd-zram-generator`.
- **Portainer memegang raw `docker.sock`** (setara akses root ke host) dan memakai tag `latest` yang tidak dipin. ADR-04 mengatur portal, bukan Portainer eksisting, tetapi inilah alasan Portainer di-bind ke `127.0.0.1` dan dimatikan saat idle.
- **`katiber_app` memakai bind mount `.:/var/www/html`** (seluruh folder proyek, termasuk compose dan kemungkinan `.env`). Jangan menaruh file cadangan di folder itu. Recreate container menyebabkan downtime singkat; jangan pakai `--build` agar image `katiber-app:custom` tidak dibangun ulang. Setelah rebind ke `127.0.0.1`, akses LAN langsung `192.168.1.25:8081` berhenti; Cloudflare Tunnel (`localhost:8081`) tetap jalan.
- **Password root `katiber_db` lemah/placeholder dan terbukti aktif.** Login `mariadb -uroot` memakai nilai `MYSQL_ROOT_PASSWORD` dari env berhasil (2026-12-19), jadi nilai itu memang password root yang berlaku. Nilainya pernah tertempel di percakapan pengembangan; anggap bocor bila itu password sungguhan. Rotasi harus terencana: `ALTER USER` di MariaDB, perbarui kredensial di `.env` `katiber_app`, dan sesuaikan env stack. Akses saat ini terbatas ke `127.0.0.1:3306` dan network `katiber-web_default`. Hindari `docker inspect` tanpa filter (`-f`) untuk container yang membawa secret.
- **Image dasar `katiber-app:custom` = `serversideup/php:fpm-nginx`.** Konfigurasi PHP-FPM/OPcache diatur lewat variabel lingkungan (`PHP_FPM_PM_CONTROL`, `PHP_FPM_PM_MAX_CHILDREN`, `PHP_MEMORY_LIMIT`, dst.), jadi image tenant bisa memakai env per paket (mis. `PHP_FPM_PM_MAX_CHILDREN=3`, `PHP_MEMORY_LIMIT=128M` untuk Starter) tanpa menulis `php-fpm.conf`. Default `max_children=20` dan `memory_limit=256M` jauh di atas batas paket; wajib di-override. Cek dokumentasi serversideup untuk `process_idle_timeout` sebelum mengandalkannya.
- **`PHP_OPCACHE_VALIDATE_TIMESTAMPS=0`** di image dasar: perubahan kode baru terbaca setelah container restart. Cocok dengan alur deploy PRD (container di-restart/recreate tiap deploy); jangan diubah tanpa alasan.
- **`Dockerfile` `katiber-app:custom` sudah ditinjau (2026-12-19):** tidak ada `COPY` kode atau secret aplikasi; aman diwarisi dari sisi kebocoran kode. Catatan: layer apt `~600 MB` (LibreOffice, tesseract) membuat image berat dan menambah permukaan serangan bila dipakai untuk semua tenant.
- **`br_netfilter` belum dimuat di VivoBook (terverifikasi 2026-12-20).** Tanpa modul ini lalu lintas dalam satu bridge tidak melewati iptables, sehingga rule tenant↔tenant di `paas_db_net` tidak berfungsi. Memuatnya mengubah perilaku semua bridge Docker (termasuk `katiber-web_default`): Docker menambahkan ACCEPT untuk lalu lintas dalam satu bridge, jadi seharusnya tetap aman, tetapi wajib diverifikasi (`katiber_app` → `katiber_db:3306`, `katiberlsmacut.my.id` 200) dan punya jalur mundur (`sysctl -w net.bridge.bridge-nf-call-iptables=0`).
- **`bridge-nf-call-iptables` harus `1` saat firewall dipakai dan diuji.** Bila `0`, rule antar-peserta di `paas_db_net` tidak berlaku dan uji tenant↔tenant gagal (terjadi 2026-12-20 karena perintah rollback ikut dijalankan). Perbaikan kecil yang belum dikerjakan: `paas-firewall.sh up` dan `test-isolation.sh` mencetak peringatan bila nilainya bukan `1`. Setelah reboot, modul dimuat lewat `modules-load.d` dengan default `1`; verifikasi di uji reboot kedua.
- **Pemakaian memori container eksisting naik setelah warm-up** (2026-12-20): `katiber_db` `140,7 MiB`/256 dan `katiber_app` `165,7 MiB`/384, dari `99,01`/`55,25` tepat setelah restart. `OOMKilled=false`. Pantau; bila mendekati batas, naikkan limit atau evaluasi (keputusan pemilik) karena anggaran RAM tenant sangat ketat.
- **Port dev bentrok:** mesin LOQ juga menjalankan proyek `sobitrack_*` (`5173`, `3307`, `8082`); `compose.yaml` root gilanglab memakai `5173` (vite), `3308`, `8083`. Geser port bila keduanya dijalankan bersamaan.
- **`katiber_app` mengizinkan swap 2× memori** (`MemorySwap=805306368`). Untuk container eksisting ini bisa diterima (zram prioritas pertama), tetapi ADR-08 (`--memory-swap` = `--memory`) berlaku untuk tenant.
- **`docker update` bukan perubahan permanen pada definisi stack/compose.** Ia bertahan melewati restart tetapi hilang saat container di-recreate (mis. redeploy stack Portainer).
- **Caddy Admin API tidak boleh di `0.0.0.0`.** Caddy ikut terhubung ke setiap `tenant_{id}_net`; listener `:2019` di semua interface akan terjangkau dari container tenant dan memberi kendali penuh atas reverse proxy. Draft Caddyfile mengikatnya ke `10.77.0.2:2019` (IP `paas_ctrl`) dengan `origins` untuk `caddy:2019`/`paas_caddy:2019`. Konsekuensi: `caddy reload`/`caddy validate` di dalam container harus memakai `--address 10.77.0.2:2019`. Format `origins` tanpa skema perlu diverifikasi lewat uji dari `paas_ctrl`.
- **Route dinamis Caddy hilang saat restart tanpa `--resume`.** Perintah container di draft memakai `caddy run ... --resume` dengan volume `caddy_config` (`autosave.json`). Akibatnya Caddyfile dasar tidak lagi dibaca setelah autosave ada; untuk mengubah konfigurasi dasar hapus `/config/caddy/autosave.json`. Portal tetap perlu rekonsiliasi route dari DB (Fase 1).
- **Caddy harus `trusted_proxies static private_ranges`** (cloudflared lokal tampak sebagai alamat privat); tanpa itu aplikasi tenant melihat `X-Forwarded-Proto: http` dan bisa loop redirect/mixed content.
- **DNS container lewat firewall:** Docker meneruskan DNS eksternal dari dalam netns container, jadi resolver LAN (mis. router) terkena aturan DROP ke `192.168.1.0/24`. `paas-firewall.sh` membaca resolver non-loopback dari `/run/systemd/resolve/resolv.conf` dan mengizinkan port `53` ke mereka. `test-isolation.sh` menguji resolusi DNS; bila gagal, resolver upstream perlu diperiksa.
- **Jendela balapan saat boot:** container tenant (`unless-stopped`) bisa naik sedikit sebelum `paas-firewall.service`. Singkat, tetapi catat; mitigasi lanjutan bila perlu: urutan `Before=` untuk unit Docker atau rule di `DOCKER-USER` yang dibuat lebih awal.
- **`EXEC=0` pada socket proxy hanya memblokir path `/exec/...`.** `POST /containers/{id}/exec` (membuat exec instance) termasuk bagian `CONTAINERS` dan diteruskan ke engine (terbukti 2026-12-20: jawaban `404` dari engine, bukan `403` dari proxy). Menjalankan exec memerlukan `POST /exec/{id}/start`, yang terbukti `403` (uji LOQ 2026-12-20, bersama `/swarm`, `/secrets`, `/build`, `/auth`). Kesimpulan desain: jangan mengandalkan `EXEC=0` sebagai satu-satunya pagar; validasi di `DockerProxyClient` tetap wajib.
- **Socket proxy:** variabel `DELETE=1` dipasang di draft karena sebagian versi memisahkan DELETE dari `POST`; bila versi yang dipakai tidak mengenalnya, `POST=1` tetap mengizinkan semua metode. Pin image ke versi/digest setelah lulus uji. Di Podman/SELinux proxy butuh `label=disable` (`compose.dev.yaml`). Ingat: `CONTAINERS=1` + `POST=1` mengizinkan pembuatan container dengan bind mount/privileged; validasi ada di `DockerProxyClient` (Fase 1).
- **`paas_shared_db`:** `MARIADB_ROOT_HOST=localhost` membuat root hanya bisa dari socket (`docker exec`). Akun provisioning tenant (CREATE DATABASE/USER, GRANT) belum dirancang; putuskan di Fase 1 (akun terpisah dari `paas_portal` yang hanya `paas_system.*`).
- **Image tenant, perilaku `serversideup/php` (diverifikasi dari dokumentasi, 2026-12-20):** semua setelan PHP/FPM/nginx adalah variabel environment (`PHP_*` untuk php.ini, `PHP_FPM_*` untuk pool); `set-id` dan `set-file-permissions` hanya jalan sebagai root saat build; `www-data` default uid 33 di Debian, sehingga bind mount milik host uid 1000 tidak bisa ditulis tanpa mengubahnya; `AUTORUN_ENABLED` default `false` (migrasi otomatis mati, biarkan). `pm.process_idle_timeout` tidak punya variabel di image terpasang; default PHP-FPM `10s` sama dengan PRD, nilai efektif dicetak oleh `test-image.sh` (`php-fpm -tt`).
- **`no-new-privileges` membuat image tenant gagal start (diverifikasi 2026-12-22 di LOQ/Podman).** Bisect pada `docker.io/gilanglab/laravel-tenant:8.3`: tanpa opsi `running`; limit memori/swap/pids `running`; bind mount `:ro,z` `running`; **`--security-opt=no-new-privileges:true` `exited` exit=100** dengan pesan `/package/admin/s6-overlay/libexec/preinit: fatal: /run belongs to uid 33 instead of 1000 ... and we're lacking the privileges to fix it`. Mekanisme: preinit s6-overlay memperbaiki kepemilikan `/run` lewat binary setuid; `no-new-privileges` melumpuhkan setuid. PRD mewajibkan `no-new-privileges` pada setiap container tenant, jadi ini **blokir untuk produksi**. **Terbukti 2026-12-22 (`stat`):** `/run` di image kita `33:33` sementara `/var/www` dan `/etc/nginx` `1000:1000`; image dasar `serversideup/php:8.3-fpm-nginx` semuanya `33:33`. Jadi chown `/run` saat build Podman/Buildah tidak tersimpan di layer (log build tetap menulis `Ownership of /run changed to 1000:1000`). Fakta dari dokumentasi s6-overlay: preinit memeriksa kepemilikan/izin `/run` terhadap EUID dan butuh `/run` writable + executable (tmpfs tanpa `noexec`); jika tak bisa memperbaiki (tanpa setuid karena `no-new-privileges`) ia berhenti exit 100; env `S6_YES_I_WANT_A_WORLD_WRITABLE_RUN_BECAUSE_KUBERNETES` (s6-overlay ≥ 3.2.1.0) melonggarkan pemeriksaan untuk `/run` yang writable semua orang. Podman `--tmpfs` **menolak opsi `uid=`** (`unknown mount option`), sedangkan Docker menerimanya, jadi `uid=1000` bukan dasar kontrak lintas-engine. Kandidat yang sedang diuji: `--tmpfs /run:rw,exec,nosuid,nodev,mode=1777` + env `S6_YES_...=1` (bisa ditanam sebagai `ENV` di Dockerfile). Alternatif bila gagal: simpan chown `/run` di layer (langkah `podman commit` di `build.sh`, atau build dengan Docker/BuildKit). **Terbukti 2026-12-22 (lanjutan, LOQ/Podman):** s6-overlay `3.2.3.2`; uji `v4`/`v5` `running` (peringatan `/run belongs to uid 0 instead of 1000, but we can still work in single-uid mapping` tidak fatal). Env sudah di-ENV-kan di `images/tenant/Dockerfile`; tmpfs tetap kontrak runtime. `test-image.sh` 10 lulus/0 gagal untuk `:8.3` dan `:8.4`. **Terbukti final 2026-12-23 di Docker VivoBook:** kedua image di-transfer (`podman save | docker load`, `:8.3` `623 MB`, `:8.4` `626 MB` di Podman; inspect Docker `1213`/`1220 MB`) dan `test-image.sh` lulus 13/13 per tag termasuk `Memory=MemorySwap`, `PidsLimit=100`, `NanoCpus=500000000`, `no-new-privileges`, tmpfs `/run`; memori idle `34,37 MiB` (`8.3`) / `26,1 MiB` (`8.4`). Kontrak runtime tmpfs berlaku di kedua engine; jalur alternatif layer-chown tidak diperlukan.
- **Podman membuang `HEALTHCHECK` pada format build OCI.** Selalu `--format docker` saat membangun di Podman, dan jangan mengandalkan `podman build` tanpa opsi itu untuk image yang akan dipakai Docker.
- **Jangan membangun image tenant di VivoBook.** `install-php-extensions` mengompilasi ekstensi; bangun di LOQ lalu kirim lewat `save | load`.
- **File kredensial tunnel** ada di `~/.cloudflared/<tunnel-id>.json`. Jangan pernah masuk repo; selalu `.gitignore`.
- **`/srv/paas` belum ada** dan `/srv` milik `root`: pembuatan butuh `sudo` dan keputusan kepemilikan/permission (uid 1000 untuk tenant, uid portal) sebelum bind mount.

### Gotchas dari kondisi repo aktual (2026-12-19)

- **PHP host vs target (teratasi sebagian):** PHP CLI host `8.5.13`, target 8.3/8.4. Platform Composer sudah dikunci `8.3.0` dan skeleton lulus di PHP 8.3.38. Tetap jalankan `composer`/`artisan` di container 8.3, bukan host, agar lockfile tidak bergeser.
- **MariaDB dev (teratasi):** `compose.yaml` kini `mariadb:10.11`. Bila volume `db_data` pernah diinisialisasi `mariadb:11`, data tidak bisa dibuka 10.11; reset dengan `podman-compose down -v` (menghapus data dev).
- **Dua file compose berbeda tujuan:** `compose.yaml` (root, dev portal, `artisan serve`) vs `infra/compose.yaml` (produksi, belum ada). Jangan menyalin `artisan serve`, bind mount `.:/var/www/html`, atau password `root` ke produksi.
- **Port dev:** `8083` (app), `5173` (vite), `3308` (db) terbuka ke semua interface secara default di compose dev; aman hanya di laptop dev.
- **`.env` lokal** sudah ter-ignore dan tidak masuk commit; pertahankan. Hanya `.env.example` yang boleh ter-track.
- **`AGENTS.md`/`CLAUDE.md`** meminta setup Laravel Boost sebelum bekerja. Jangan memasangnya otomatis tanpa persetujuan pemilik; ini menambah dependensi dan file konfigurasi.
- **Breeze vs Tailwind v4 (sesi #26):** `breeze:install blade` (Breeze 2.4) men-downgrade `tailwindcss` v4→v3.1, menambah `postcss.config.js`/`tailwind.config.js`, dan menghapus plugin `@tailwindcss/vite` dari `vite.config.js`. Itu konflik dengan DaisyUI v5 (wajib Tailwind v4). Diperbaiki: `vite.config.js` dikembalikan seperti skeleton (plugin tailwindcss v4 + fonts), kedua config file Breeze dihapus, `app.css` memakai `@import "tailwindcss"` + `@plugin "@tailwindcss/forms"` + `@plugin "daisyui"`, `autoprefixer`/`postcss` di-uninstall, `alpinejs` dipertahankan sebagai dependency (sempat ikut terhapus oleh `npm uninstall -D alpinejs` lalu di-install ulang). `php artisan breeze:install` di container PHP gagal pada langkah npm-nya (`npm: not found`, tidak ada Node di image PHP) — scaffolding tetap terpasang; build aset selalu lewat container `vite`. Jangan menjalankan ulang `breeze:install` tanpa memeriksa diff `package.json`/`vite.config.js`.
- **Provisioner MariaDB (sesi #28) — tiga jebakan yang terbukti:** (1) Koneksi provisioner **tanpa database default** (`'database' => ''` di koneksi `provisioner`): MariaDB menolak memilih skema pada connect bila user tidak punya privilege di skema itu (error 1044) — provisioner memang tidak boleh punya akses ke `paas_system`. DSN `dbname=` kosong diterima PDO. (2) **Tanpa `FLUSH PRIVILEGES`** di kode provisioning: statement itu butuh privilege `RELOAD`; `CREATE USER`/`GRANT` langsung berlaku tanpa flush. (3) Grant pola database tenant harus **tanpa escape underscore** — `` GRANT ALL ON `tenant_%`.* … WITH GRANT OPTION ``. Pola `` tenant\_% `` (escaped) terbukti gagal saat `GRANT` (1044) walau `CREATE DATABASE` cocok; `WITH GRANT OPTION` wajib agar provisioner boleh meneruskan privilege ke user tenant. SQL akun produksi (Stage 1I, jalankan sebagai root `paas_shared_db` via `docker exec`): `CREATE USER 'paas_provisioner'@'%' IDENTIFIED BY '<password env portal>'; GRANT CREATE USER ON *.* TO 'paas_provisioner'@'%'; GRANT ALL PRIVILEGES ON \`tenant_%\`.* TO 'paas_provisioner'@'%' WITH GRANT OPTION;`
- **Health check deploy harus lewat Caddy, bukan IP container (sesi #29).** Siklus manual Stage 1E membuktikan: container pada `paas_docker_net` tidak bisa me-route ke IP container di `tenant_{id}_net` (bridge terpisah, `cURL error 7`). Portal juga tidak berada di network tenant. Karena itu health check Stage 1G memakai `Host: {slug}.gilanglab.web.id` ke Caddy (`caddy:8088` dari `paas_ctrl`) setelah route terdaftar — sekalian membuktikan route Caddy benar.
- **Semantik Admin API Caddy (terbukti sesi #30):** `PUT /config/.../routes` pada key yang sudah ada -> **409** "key already exists"; `POST` ke path yang sama mengharapkan **satu route object** (append), bukan array penuh (error unmarshal). Pola yang benar: `GET /config` penuh → ganti `apps.http.servers[srv0].routes` → `POST /load`. `DockerProxyClient`: disconnect network adalah **POST** (DELETE -> 405), dan Podman compat membalas **500 "is not connected to network"** bahkan setelah pemutusan terjadi — client memperlakukannya sebagai sukses idempotent. Di LOQ bind mount tenant dari host Fedora butuh label SELinux (`:z` pada uji, atau `chcon -t container_file_t` untuk folder manual) — di produksi Docker/Ubuntu tidak berlaku. Route hasil `/load` bertahan setelah restart `paas_caddy` (autosave `--resume` terbukti sesi #30).

### Keputusan yang menunggu pemilik

AI tidak boleh memutuskan butir berikut sendiri; tunggu persetujuan eksplisit.

1. **Target RAM Fase 0:** DoD `available ~3,1 GiB` vs terukur `2,7–2,9 GiB` dengan infra menyala. Turunkan DoD atau cari penghematan (mis. Portainer tetap mati, evaluasi limit `katiber_*`).
2. ~~Basis image tenant~~ **Diputuskan 2026-12-20:** ADR-11 (satu Dockerfile berparameter dari `serversideup/php`) dan ADR-12 (tanpa LibreOffice/tesseract/poppler).
3. **Rotasi password root `katiber_db`:** nilai lemah dan pernah tertempel di percakapan; rotasi terencana (`ALTER USER` + `.env` `katiber_app` + env stack).
4. **Ingress usang `ai.gilanglab.web.id → localhost:3000`** dan tiga network bekas (`npm_default`, `source_default`, `traffic-controller_default`): pertahankan atau bersihkan.
5. ~~**Akun provisioning tenant di MariaDB**~~ **Diputuskan & diterapkan sesi #28 (opsi 1 pemilik):** akun khusus `paas_provisioner`, terpisah dari `paas_portal`, hak `CREATE USER` global + `ALL … WITH GRANT OPTION` pada pola `` tenant_% `` saja; kredensial hanya lewat env `DB_PROVISIONER_*`. Pembuatan akun produksi di `paas_shared_db` dilakukan manual saat Stage 1I (SQL lengkap di Session Log #28) — belum dibuat di server produksi.
6. **Versi socket proxy:** pin ke tag/digest tertentu setelah lulus uji (saat ini `latest`).

---

## 8. Perintah Verifikasi Standar

### Server (VivoBook)
```bash
free -h && swapon --show && zramctl          # RAM available ~3,1 GiB; zram prio 100 > /swapfile -1
docker ps --format 'table {{.Names}}\t{{.Image}}\t{{.Ports}}\t{{.Status}}'
docker stats --no-stream                     # cek limit memori & pemakaian aktual
docker inspect -f '{{.Name}} mem={{.HostConfig.Memory}} swap={{.HostConfig.MemorySwap}} cpu={{.HostConfig.NanoCpus}}' $(docker ps -q)
ss -tlnp | grep -E ':(22|3306|8081|8088|9000|9090)\b'   # pastikan binding 127.0.0.1 sesuai
sudo iptables -S DOCKER-USER; sudo iptables -S INPUT   # rule isolasi tenant terpasang
sudo ufw status verbose                      # status ufw sebenarnya
df -h /srv /dev/sda2
systemctl is-active cloudflared && cat /etc/cloudflared/config.yml
curl -sI https://katiberlsmacut.my.id | head -1    # harus 200
# Uji isolasi dari container dummy (harus GAGAL / timeout):
docker run --rm --network <tenant_net_uji> alpine sh -c 'wget -T3 -qO- http://192.168.1.25:9090; wget -T3 -qO- http://127.0.0.1:3306'
```

### Lokal (LOQ)
```bash
git status --short && git log --oneline -5
podman-compose up -d                         # stack DEV (compose.yaml root)
composer check-platform-reqs                 # jalankan juga di dalam container PHP 8.3
php artisan migrate --seed
php artisan test
./vendor/bin/pint --test                     # lint (jika Pint terpasang; belum diverifikasi)
# setelah infra/compose.yaml ada:
podman-compose -f infra/compose.yaml config -q && podman-compose -f infra/compose.yaml up -d
```

---

## 9. Protokol Update `HANDOFF.md`

Di **akhir setiap sesi coding**, sebelum selesai:

1. Perbarui **Tanggal update**, **Fase aktif**, dan **Status keseluruhan** (persentase jujur).
2. Sinkronkan **Inventaris Repo** (Bagian 4) dengan hasil `git status`/`ls -R`; hanya tulis file yang benar-benar ada.
3. Centang `[x]` **hanya** bila ada bukti (file ada / perintah verifikasi lulus). Jangan mengarang progres.
4. Tulis ulang **Exact Next Actions** (maks. 5, lengkap lokasi file/command + kriteria selesai).
5. Tambah kendala/gotcha baru ke Bagian 7; keputusan arsitektur baru ditambahkan sebagai **ADR berikutnya** (ADR-10, dst.).
6. Tambah satu entri di **Session Log** (di bawah, urut terbaru di bawah).
7. **Jangan menghapus ADR atau riwayat Session Log.** ADR yang diubah ditandai `SUPERSEDED by ADR-xx`, bukan dihapus.

---

## 10. Session Log

| Tanggal | Sesi | Ringkasan | File berubah | Kendala / Catatan |
|---|---|---|---|---|
| 2026-12-19 | #0 | Inisialisasi `HANDOFF.md` dari `PRD.md`. Inspeksi repo: hanya `prd.md` (24.594 byte), bukan git repo, tanpa kode/config. Progres dicatat **0%**. Tidak ada kode aplikasi yang ditulis. | `HANDOFF.md` (baru) | `prd.md` bernama huruf kecil, perlu rename ke `PRD.md`. Status server tidak bisa diverifikasi dari sesi ini. 3 catatan ambiguitas PRD dicatat di Bagian 7. |
| 2026-12-19 | #1 | Repo di-`git init -b main`, `prd.md` → `PRD.md`, commit awal `7839c1b` (63 file: skeleton Laravel 13 + `PRD.md` + `HANDOFF.md`). `HANDOFF.md` disinkronkan: inventaris repo, ADR-10 (portal di root), progres Fase 1 (skeleton `[x]`), Exact Next Actions, gotchas baru. Belum ada perubahan di server produksi. | `HANDOFF.md` (update) | Selisih PHP host 8.5.13 vs target 8.3/8.4; dev `mariadb:11` vs prod `10.11`; Laravel Boost (`AGENTS.md`/`CLAUDE.md`) belum diputuskan. Isi `package.json` & hasil `php artisan test` belum diverifikasi. |
| 2026-12-19 | #2 | Validasi skeleton di container PHP 8.3.38: `composer check-platform-reqs` sukses, `composer validate` valid, `php artisan test` 2 lulus. Commit `eb89109`: `mariadb:11` → `10.11` di `compose.yaml`, `config.platform.php = 8.3.0` (lock hanya berubah `content-hash` + `platform-overrides`). Exact Next Actions digeser: audit VivoBook jadi #1, ditambah Fase 1a. | `HANDOFF.md` (update) | Pager `less` Git sempat menahan output; `core.pager=cat` sudah diset global di LOQ. Belum diverifikasi: `package.json`, Pint, `podman-compose up`. |
| 2026-12-19 | #3 | Audit baseline VivoBook (read-only, 18:37 WIB). Terverifikasi: `open-webui` mati `restart=no`, `katiberlsmacut.my.id` 200, `katiber_db` loopback-only. Belum ada: zram, limit memori semua container (`mem=0`), `/srv/paas`, rule `DOCKER-USER` (chain kosong), ingress `:8088`. `HANDOFF.md`: tabel Hasil audit (Bagian 3), checkbox Fase 0 beranotasi, Next Actions disusun ulang (lengkapi audit → hardening → infra → image → Fase 1a), gotchas audit. | `HANDOFF.md` (update) | available RAM `2,8 GiB` < target `~3,1`; `portainer restart=always`; `8081`/`9000` masih `0.0.0.0`; Cockpit `*:9090`; `DOCKER-USER` saja tak menjangkau container→host (butuh `INPUT`); ingress `ai.gilanglab.web.id → :3000` usang. Belum diketahui: OS, versi Docker, backend iptables, cara container eksisting dibuat. |
| 2026-12-19 | #4 | Audit lanjutan VivoBook (read-only). Tercatat: Linux Mint 22.3, kernel `7.0.0-31-generic`, Docker `29.8.0`, Compose `v5.5.1`, iptables nf_tables; `INPUT` policy `ACCEPT` (hanya `ts-input`); `katiber_app` dikelola compose, `katiber_db` stack Portainer, `portainer` `docker run`; modul zram tersedia tetapi paket belum terpasang; tidak ada listener `:3000`. Next Actions disusun ulang: zram → hardening eksisting → infra+firewall → image tenant → Fase 1a. | `HANDOFF.md` (update) | Status ufw sebenarnya belum pasti; network mana dipakai `katiber_*` belum dicek; lima network bridge milik proyek lain ada di host. Belum ada perubahan di server. |
| 2026-12-19 | #5 | Pra-cek zram (read-only). `systemd-zram-generator 1.1.2-3` tersedia (noble/universe); `ufw` `inactive`; jaringan container: `katiber_app` (`katiber-web_default` + `sistem-administrasi-organisasi_default`), `katiber_db` (`katiber-web_default`), `portainer` (`bridge`). `HANDOFF.md`: status ufw dan pemakaian network dipastikan, gotchas diperbarui. | `HANDOFF.md` (update) | Instalasi zram belum dijalankan; belum ada perubahan di server. |
| 2026-12-19 | #6 | zram dipasang di VivoBook: `systemd-zram-generator 1.1.2-3`, `/dev/zram0` `1024M` `zstd` prio `100`, swap total `5,0Gi`, unit `dev-zram0.swap` `active`; `katiberlsmacut.my.id` tetap 200. Pengukuran pertama (`swapon`/`free` sesaat setelah `start`) belum menampilkan zram; pengukuran ulang menampilkannya. Next Actions: hardening eksisting (urutan `katiber_db` → `katiber_app` → `portainer`), uji reboot, lalu Fase 0b/0c/1a. | `HANDOFF.md` (update) | Persistensi zram setelah reboot belum diuji. RAM available tetap `2,8 GiB` (zram tidak menambahnya). Config asli `katiber_app`, `katiber_db`, `portainer` belum dilihat. |
| 2026-12-19 | #7 | Data hardening terkumpul: `portainer` dibuat via `docker run` (bind `docker.sock` + volume `portainer_data`, hanya `:9000` dipublish, `restart=always`); compose `katiber_app` 20 baris (bind mount `.:/var/www/html`, network `default` + eksternal `katiber-web_default`). Next Action #1 dirinci per langkah (a `katiber_app`, b `katiber_db`, c `portainer`) dengan rollback. | `HANDOFF.md` (update) | Isi stack `katiber_db` (Portainer) belum dilihat. Belum ada perubahan di server pada sesi ini. |
| 2026-12-19 | #8 | Hardening langkah a: `katiber_app` di-recreate dengan `127.0.0.1:8081:8080` dan `mem_limit: 384m`. Terverifikasi: port `127.0.0.1:8081->8080/tcp`, `Memory=402653184`, `healthy`, `http://127.0.0.1:8081` 200, `https://katiberlsmacut.my.id` 200. Fase 0: item `katiber_app` dicentang; `katiber_db` dan `portainer` dipisah jadi item sendiri, belum. | `HANDOFF.md` (update) | Isi stack `katiber_db` belum dilihat (langkah b tertahan). RAM available setelah perubahan belum dicatat. Backup compose masih di `~` VivoBook. |
| 2026-12-19 | #9 | `docker inspect` penuh `katiber_app`/`katiber_db`/`portainer` dicatat (Bagian 3). Temuan: `katiber_app` berbasis `serversideup/php:fpm-nginx` (konfigurasi via env, default `max_children=20`); `katiber_db` stack Portainer `katiber-web` dengan bind `mariadb_data` dan password root placeholder di env; file stack terbaca di host lewat volume Portainer; `katiber_app` kini `Memory=402653184`, `MemorySwap=805306368`. Langkah b diganti sementara via `docker update` karena Portainer tidak terjangkau. | `HANDOFF.md` (update) | Password root `katiber_db` lemah dan sempat tertempel di percakapan. `Dockerfile` `katiber-app:custom` belum ditinjau (risiko mewarisi kode katiber ke image tenant). Belum ada perubahan server pada sesi ini. |
| 2026-12-19 | #10 | `katiber_db` dibatasi runtime lewat `docker update --memory 256m --memory-swap 512m` (terverifikasi `268435456`/`536870912`, `innodb_buffer_pool_size` 128 MiB, 54,94 MiB dipakai, `katiberlsmacut.my.id` 200). `Dockerfile` `katiber-app:custom` ditinjau: tanpa `COPY` kode, `FROM serversideup/php:8.3-fpm-nginx`, layer apt `~600 MB`. Login root DB dengan password dari env berhasil (password placeholder terbukti aktif). Fase 0 `katiber_db` dipecah: runtime `[x]`, permanen di stack `[ ]`. Basis image tenant `:8.4` ditandai ambigu. | `HANDOFF.md` (update) | Limit `katiber_db` belum permanen di stack Portainer; langkah c (`portainer`) belum dijalankan. Pemilik sedang di LAN, jadi stack bisa diedit sekarang. |
| 2026-12-19 | #11 | Hardening eksisting selesai. `katiber_db`: limit permanen di stack (container di-recreate, `268435456`/`536870912` tetap). `portainer`: di-recreate di `127.0.0.1:9000`, `restart=no`. `katiberlsmacut.my.id` 200 di tiap langkah. RAM: used `894Mi`, available `2,8Gi` (belum steady state). Next Actions digeser: uji reboot → Fase 0b → Fase 0c → Fase 1a → dokumentasi server ke repo. | `HANDOFF.md` (update) | Uji reboot belum dilakukan. Target available `~3,1 GiB` belum tercapai. Portainer masih menyala sampai dimatikan manual. |
| 2026-12-19 | #12 | Uji reboot pertama lulus (zram persisten; `katiber_*` naik sendiri dengan limit/binding baru; `portainer` tidak naik; `cloudflared`/`tailscaled`/`docker` `active`; 200). Dirancang Fase 0b: paket `infra-fase0b.zip` (compose infra, Caddyfile, `paas.cnf`, firewall `PAAS-FWD`/`PAAS-IN`, unit systemd, `test-isolation.sh`), rencana alamat `10.77.0.0/16`. Referensi resmi diperiksa: variabel `docker-socket-proxy`, opsi `admin`/`trusted_proxies` Caddy. Next Actions: Fase 0b diuji dulu, lalu reboot kedua, 0c, 1a, dokumentasi. | `HANDOFF.md` (update), `infra-fase0b.zip` (baru, belum di repo) | Draft **belum diuji** (hanya sintaks YAML/bash divalidasi). Hal yang wajib dibuktikan: `br_netfilter`, format `origins` Caddy, DNS tenant, opsi Compose di Podman, akses socket proxy di AppArmor/SELinux. Target RAM available `~3,1 GiB` belum tercapai (`2,9`). |
| 2026-12-20 | #13 | Uji draft Fase 0b di LOQ (Podman 6.2.1): `.env` dibuat (password acak, ter-ignore git), `podman-compose up -d` sukses untuk `paas_caddy`, `paas_docker_proxy`, `paas_shared_db`; `healthz` `ok`; proxy meneruskan API Podman. Temuan: `POST /containers/x/exec` diteruskan proxy (engine menjawab 404), karena `EXEC=0` hanya mengatur `/exec/...`; ekspektasi uji awal (403) salah dan dikoreksi. | `HANDOFF.md` (update) | Belum diverifikasi: `/exec/x/start` = 403, health `paas_shared_db`, IP statis, Admin API Caddy dari `paas_ctrl`, login `paas_portal`/root. VivoBook belum disentuh. |
| 2026-12-20 | #14 | Uji draft Fase 0b di LOQ **selesai dan lulus**: proxy memblokir `/swarm`, `/secrets`, `/exec/x/start`, `/build`, `/auth` (403) dan mengizinkan `/version`, `/info`, `/containers/json`, `/networks` (200); `paas_caddy` dan `paas_shared_db` `healthy`; IP statis sesuai rencana; Admin API Caddy terjangkau dari `paas_ctrl`; `paas_portal` bisa login, `root` dari jaringan ditolak. Next Action #1 dirinci untuk VivoBook (rsync, `.env`, pra-cek, compose, firewall). | `HANDOFF.md` (update) | VivoBook belum disentuh untuk Fase 0b. Belum terbukti di mesin nyata: `br_netfilter`, rule `PAAS-FWD`/`PAAS-IN`, DNS tenant lewat firewall. |
| 2026-12-20 | #15 | Commit `1bb9cbb` (LOQ): `HANDOFF.md` + 8 file `infra/`. Stack infra dipasang di VivoBook (`/srv/paas/infra`, rsync tanpa `.env`, `.env` dibuat di server): tiga container `Up`, `healthz` `ok`, `katiberlsmacut.my.id` 200; RAM available `2,7Gi`. Pra-cek: tidak ada route `10.77.*`, port `8088` bebas, `br_netfilter` belum dimuat. Kesalahan langkah: blok verifikasi Docker sempat dijalankan di LOQ (tanpa dampak). File liar di root repo LOQ (potongan `sh -c ...`) belum ter-commit, perlu dihapus. | `HANDOFF.md` (update) | Belum terverifikasi di VivoBook: health `paas_caddy`/`paas_shared_db`, IP statis, blokir proxy, Admin API (Docker); memuat `br_netfilter`; `paas-firewall.sh up` dan `test-isolation.sh`. |
| 2026-12-20 | #16 | Verifikasi Docker di VivoBook lulus (health, IP, proxy 403/200, Admin API). `br_netfilter` dimuat + dipersist; `paas-firewall.sh up` dipasang manual; `test-isolation.sh` 12 lulus/1 gagal, kegagalan tenant↔tenant dijelaskan oleh `bridge-nf-call-iptables=0` (rollback ikut dijalankan secara keliru). Commit `cc8ab36` (HANDOFF). | `HANDOFF.md` (update) | Perlu: set sysctl `1` dan ulangi uji (target 13/0), pasang `paas-firewall.service`, uji reboot kedua. File liar 17,5 KB di root repo LOQ masih ada (belum ter-commit; periksa lalu hapus). |
| 2026-12-20 | #17 | `bridge-nf-call-iptables` dikembalikan ke `1`; `test-isolation.sh` **13 lulus, 0 gagal** (termasuk tenant↔tenant di `paas_db_net`). `paas-firewall.service` dipasang (`enabled`, `active`), jump `DOCKER-USER → PAAS-FWD` dan `INPUT → PAAS-IN` (sebelum `ts-input`) terverifikasi; `katiberlsmacut.my.id` 200. Fase 0b selesai. File liar di root repo LOQ sudah hilang. Commit `52ccc21`. `HANDOFF.md`: checkbox Fase 0 diperbarui, Next Actions disusun ulang, bagian "Keputusan yang menunggu pemilik" ditambahkan. | `HANDOFF.md` (update) | Persistensi firewall setelah reboot belum teruji; target RAM `~3,1 GiB` belum tercapai (`2,7`); image tenant (0c) belum dikerjakan. |
| 2026-12-20 | #18 | Uji reboot kedua **lulus** (4 menit setelah boot): service `active`, sysctl `1` otomatis, rule firewall bertahan, lima container naik sendiri (tiga dengan healthcheck `healthy`), `portainer` tidak naik, zram prio `100`, `healthz` `ok`, `katiberlsmacut.my.id` 200, `test-isolation.sh` 13/0, available `2,8Gi`. Fase 0b ditutup. Next Actions: 0c, 1a, dokumentasi server, perbaikan kecil, ingress Cloudflare. | `HANDOFF.md` (update) | Image tenant (0c) dan keputusan target RAM masih menunggu. Jendela balapan firewall vs container saat boot belum dibuktikan (hanya diamati tidak bermasalah). |
| 2026-12-20 | #19 | Pemilik menyetujui basis image tenant (ADR-11) dan tanpa LibreOffice/tesseract (ADR-12). Dokumentasi `serversideup/php` diperiksa: UID lewat `docker-php-serversideup-set-id` saat build, konfigurasi lewat env, tag `8.3-fpm-nginx`/`8.4-fpm-nginx`. Paket `images-tenant.zip` (Dockerfile berparameter, `build.sh`, `test-image.sh`) diserahkan; sintaks bash divalidasi, **build dan uji belum dijalankan**. | `HANDOFF.md` (update), `images-tenant.zip` (baru, belum di repo) | Belum terbukti: build di Podman (`--format docker`), nilai efektif idle timeout FPM, limit di Docker, ukuran image, memori idle. |
| 2026-12-20 | #20 | Build image tenant `8.3` (`623 MB`) dan `8.4` (`626 MB`) sukses di LOQ; log memastikan `www-data` = `1000:1000`. `test-image.sh`: container uji langsung berhenti pada kedua tag (2 lulus semu, 18 gagal; lulus ekstensi ternyata palsu karena `exec` gagal dihitung kosong = lulus). Skrip diperbaiki (log/State saat berhenti, `exec` gagal = FAIL) dan `images-tenant.zip` diperbarui. Transfer `podman save | ssh docker load` sempat dimulai. | `HANDOFF.md` (update), `images-tenant.zip` (diperbarui) | Penyebab container berhenti belum diketahui (kandidat: `no-new-privileges` dengan s6-overlay non-root, limit rootless, bind mount `:ro`); butuh log. Perlu ditentukan apakah image di VivoBook sudah termuat (`docker images`) dan dibersihkan bila Dockerfile berubah. |
| 2026-12-22 | #21 | Bisect container uji image tenant di LOQ: `v0` tanpa opsi `running`; `v2` (limit memori/swap/pids) `running`; `v3` (bind mount `:ro,z`) `running`; `v1` (`no-new-privileges`) `exited` exit=100 dengan `/run belongs to uid 33 instead of 1000` dari preinit s6-overlay. Di VivoBook `docker images | grep laravel-tenant` kosong (transfer tidak selesai, tidak ada yang perlu dibersihkan). | `HANDOFF.md` (update) | `no-new-privileges` wajib menurut PRD, jadi harus dibuat bekerja. Belum terbukti: `stat /run` (33 vs 1000), `--tmpfs /run` sebagai perbaikan, dan perilaku pada Docker/BuildKit. |
| 2026-12-22 | #22 | `stat` membuktikan `/run` `33:33` di image tenant (dan di image dasar), sedangkan `/var/www` dan `/etc/nginx` `1000:1000`: chown `/run` tidak tersimpan dari build Podman. `--tmpfs /run:...uid=1000` ditolak Podman (`unknown mount option`), kesalahan saya pada perintah uji. Referensi s6-overlay diperiksa: pemeriksaan `/run` di preinit, env `S6_YES_I_WANT_A_WORLD_WRITABLE_RUN_BECAUSE_KUBERNETES` (≥ 3.2.1.0). | `HANDOFF.md` (update) | Belum terbukti: `v4`/`v5` (tmpfs `mode=1777` + env) berjalan; versi s6-overlay di image; perilaku pada Docker di VivoBook. |
| 2026-12-22 | #23 | Perbaikan `no-new-privileges` **terbukti di LOQ/Podman**: s6-overlay `3.2.3.2`; `v4`/`v5` (tmpfs `/run` `mode=1777` + env) `running`. Env di-ENV-kan ke `images/tenant/Dockerfile`; `test-image.sh` diperbarui (tmpfs, mount engine-aware `:ro,z` Podman / `:ro` Docker, asersi tmpfs cabang Docker). Rebuild + uji: `:8.3` **10 lulus/0 gagal** (idle `34,66 MiB`) dan `:8.4` **10 lulus/0 gagal** (idle `35,81 MiB`), `process_idle_timeout=10` terkonfirmasi. Header + inventaris repo disinkronkan (`images/tenant/` masih untracked). | `HANDOFF.md`, `images/tenant/Dockerfile`, `images/tenant/test-image.sh` (ter-commit bersama sesi ini) | Belum terbukti di Docker VivoBook: opsi tmpfs `mode=`, asersi limit (`Memory=MemorySwap`, `PidsLimit`, `NanoCpus`), transfer `save \| load`. Checkbox Fase 0c tetap `[ ]` sampai uji Docker lulus. |
| 2026-12-23 | #24 | **Fase 0c selesai.** Commit `8441e85` (`images/tenant/` + HANDOFF #23). Transfer kedua image ke VivoBook via SSH LAN (`podman save --format docker-archive \| ssh … docker load`; percobaan via Tailscale terputus karena laptop ditutup pemilik, diulang via LAN `192.168.1.25`): `Loaded image: gilanglab/laravel-tenant:8.3` dan `:8.4`. `test-image.sh` di Docker VivoBook: **13 lulus/0 gagal per tag** (termasuk limit `Memory=MemorySwap=256m`, `PidsLimit=100`, `NanoCpus=500000000`, `no-new-privileges`, tmpfs `/run`); memori idle `34,37 MiB` (`8.3`) / `26,1 MiB` (`8.4`); `katiberlsmacut.my.id` tetap 200, `available 2,7Gi`. Checkbox Fase 0c dicentang `[x]`; Next Actions ditulis ulang (1a jadi #1). | `HANDOFF.md` (update) | Keputusan target RAM (DoD `~3,1 GiB` vs terukur `2,7 GiB`) tetap menunggu pemilik. Berikutnya: Fase 1a fondasi domain portal di LOQ. |
| 2026-12-23 | #25 | **Fase 1a fondasi domain selesai.** `users` +`role`/`status`; migrasi `plans`, `subscriptions`, `projects`, `project_domains`, `deployments`, `backups`, `audit_logs` sesuai PRD bag. 7 (tambahan `plans.max_custom_domains` karena PRD bag. 4 membatasi Pro maks. 2 domain tanpa kolom padanan; `projects.subscription_id` nullable agar draft bisa dibuat sebelum aktivasi); model Eloquent + relasi + casts `encrypted`/`encrypted:array`; `PlanSeeder` Starter/Standard/Pro (harga IDR **placeholder** 15000/35000/75000 — keputusan pemilik); `DatabaseSeeder` memanggil `PlanSeeder`, user test hanya di `local`. Gotcha dev baru: volume `db_data` lama: `root@'%'` hanya punya `USAGE` — diperbaiki dengan `GRANT ALL … WITH GRANT OPTION` khusus container dev (root/root). Verifikasi di container PHP 8.3.38 + MariaDB 10.11.20: `migrate:fresh --seed` sukses, `php artisan test` **7 lulus** (5 baru: seeder, unik slug/domain/container, roundtrip encrypted), Pint bersih. Laravel Boost **tidak** dipasang (gotcha HANDOFF: butuh persetujuan eksplisit pemilik). | `database/migrations/*`, `app/Models/{Plan,Subscription,Project,ProjectDomain,Deployment,Backup,AuditLog,User}.php`, `database/seeders/{PlanSeeder,DatabaseSeeder}.php`, `tests/Feature/{CreatePlanTableTest,ProjectConstraintsTest}.php`, `HANDOFF.md` | Harga plan placeholder menunggu keputusan pemilik. Stage 0B (pin socket-proxy, warning firewall, server-notes, ingress) belum dikerjakan — masuk antrean setelah 1B atau disela bila perlu. Berikutnya: Stage 1B auth/role/frontend. |
| 2026-12-23 | #26 | **Stage 1B selesai (pilihan pemilik: Breeze).** Remote `origin` SSH ke `git@github.com:Yeay-15/gilanglab-hosting.git` dipasang; repo terkonfirmasi ada dan kosong (`git ls-remote` tanpa ref). Push pertama **gagal**: belum ada credential helper/`gh`, dan public key lokal `id_ed25519` (komentar `gilang@LAPTOP-BQA8NNJP`) belum terdaftar di GitHub (`Permission denied (publickey)`) — menunggu pemilik menambahkan public key tersebut ke GitHub Settings → SSH keys, lalu `git push -u origin main`. Breeze 2.4 (Blade) terpasang di container PHP 8.3; langkah npm bawaan Breeze gagal (tidak ada Node di image PHP) sehingga aset dibangun lewat container `vite`. Konflik versi diperbaiki: downgrade Tailwind v4→v3 dari Breeze dibalik (DaisyUI v5 wajib v4) — lihat gotcha Breeze di Bagian 7. Frontend: Tailwind v4 + `@tailwindcss/forms` + DaisyUI 5 + Alpine (`npm run build` sukses). Backend: middleware `EnsureRole` (alias `role`), `trustProxies(at:'*')`, grup route `admin/*`, view `admin/dashboard` stub, registrasi default `role=client` (test). Sesi sempat terputus restart server di tengah penulisan HANDOFF; dilanjutkan tanpa mengulang pekerjaan. | `composer.{json,lock}`, `package.{json,-lock.json}`, `app/Http/{Controllers/Auth,Controllers/ProfileController,Middleware/EnsureRole,Requests,View}`, `resources/{css/app.css,js/app.js,views/{auth,components,layouts,profile,admin,dashboard}}`, `routes/{web,auth}.php`, `bootstrap/app.php`, `tests/Feature/{Auth,ProfileTest,RoleMiddlewareTest}.php`, `HANDOFF.md` | Push GitHub menunggu public key didaftarkan pemilik. Admin pertama belum dibuat (manual via tinker saat deploy). Berikutnya: Stage 1C katalog plan & langganan manual + indikator slot RAM. |
| 2026-12-23 | #27 | **Push GitHub pertama sukses + Stage 1C selesai.** Pemilik mendaftarkan public key `id_ed25519`; `git push -u origin main` berhasil (`* [new branch] main -> main`, tracking `origin/main`) — seluruh commit s.d. `3fdb609` kini di `github.com/Yeay-15/gilanglab-hosting`. **Stage 1C:** `config/paas.php` (budget RAM 2,200 MiB env `PAAS_RAM_BUDGET_MB`, URL Docker API & Caddy Admin API untuk stage berikutnya); `Subscription::allocatedRamMb()` + `planFitsBudget()`; client: katalog `/plans` (plan aktif saja) + request subscribe → `pending` (keputusan: satu user satu subscription `pending`/`active`), halaman `/subscriptions`; admin: kelola plan (toggle aktif), daftar subscription + indikator slot RAM, approve (+1 bulan; ditolak bila tidak muat budget), suspend, extend. Views DaisyUI (card plan, badge status, stats slot RAM). Verifikasi: `php artisan test` **41 lulus** (7 baru `SubscriptionFlowTest` termasuk penolakan approve saat budget penuh), Pint PASS 73 files, `npm run build` sukses. | `config/paas.php`, `app/Models/Subscription.php`, `app/Http/Controllers/{PlanController,SubscriptionController,Admin/PlanController,Admin/SubscriptionController}.php`, `routes/web.php`, `resources/views/{plans,subscriptions,admin/plans,admin/subscriptions,admin/dashboard}.blade.php`, `tests/Feature/SubscriptionFlowTest.php`, `HANDOFF.md` | Desain akun MariaDB provisioning tenant (Stage 1D) masih menunggu keputusan pemilik. Harga plan masih placeholder. Berikutnya: Stage 1D CRUD project + provisioning + editor env. |
| 2026-12-23 | #28 | **Stage 1D selesai (opsi 1 pemilik).** Akun dev `paas_provisioner@'%'` dibuat di MariaDB dev lokal (password hanya di `.env` ter-ignore; `.env.example` ditambah `DB_PROVISIONER_*`); koneksi `provisioner` khusus di `config/database.php` (tanpa database default — lihat gotcha). `TenantDatabaseProvisioner`: validasi identifier regex ketat + password alfanumerik 24 char, `CREATE DATABASE`/`CREATE USER`/`GRANT` (tanpa `FLUSH`) dan `drop()`; `TenantEnvFactory`: template env awal + kunci terkunci selalu ditimpa nilai sistem + parser/renderer KEY=VALUE; `GitRepoUrl` rule allowlist github/gitlab. CRUD project (index/create/store/show/update nama-branch/editor env/destroy) dengan validasi slug+reserved PRD, kuota `max_projects`, subscription aktif wajib; kegagalan provisioning menghapus row project. Bug diperbaiki: insert pertama memakai nama placeholder unik (final berbasis id). Tiga jebakan MariaDB provisioner ditemukan lewat `TenantProvisionerIntegrationTest` sungguhan (koneksi tanpa skema, tanpa FLUSH/RELOAD, pola grant `tenant_%` tanpa escape + `WITH GRANT OPTION`) — didokumentasikan di Bagian 7 beserta SQL akun produksi. Verifikasi: suite **48 lulus** (141 assertions; 6 test Stage 1D + 1 integrasi MariaDB, tanpa sisa DB/user `tenant_9999_ab12`), Pint PASS 81 files, `npm run build` sukses. Keputusan dicatat: keputusan menunggu #5 provisioning ditandai selesai (implementasi dev; akun produksi menyusul Stage 1I). | `config/database.php`, `.env.example`, `app/Services/{Database/TenantDatabaseProvisioner,Environment/TenantEnvFactory}.php`, `app/Rules/GitRepoUrl.php`, `app/Http/{Controllers/ProjectController,Requests/StoreProjectRequest,Requests/UpdateProjectRequest}.php`, `routes/web.php`, `resources/views/projects/{index,create,show}.blade.php`, `tests/Feature/{ProjectProvisioningTest,TenantProvisionerIntegrationTest}.php`, `HANDOFF.md` | Akun `paas_provisioner` produksi belum dibuat (Stage 1I; SQL di Bagian 7). Deploy key SSH private repo belum dibuat (masuk pipeline deploy Stage 1G/Fase 2 — checkbox repo private di form saat ini hanya penanda metadata). Harga plan masih placeholder. Berikutnya: Stage 1E `DockerProxyClient`. |
| 2026-12-23 | #29 | **Stage 1E selesai.** `DockerProxyClient` (HTTP facade ke socket-proxy, base URL `config/paas.php docker_api_url`): network create (subnet eksplisit)/delete, container create/start/stop/restart/remove/inspect/stats(stream=false)/wait/logs, `DockerProxyException` bawa status+body. `buildTenantSpec(Project)` template tertutup dari plan: image tenant sesuai `php_version`, `Memory=MemorySwap=ram×1MiB` (ADR-08), `NanoCpus`, `PidsLimit=100`, `no-new-privileges`, tmpfs `/run` mode=1777, bind `current:/var/www/html:ro`, restart `unless-stopped`, network tenant + `paas_db_net`, env tenant + override FPM per tier (256→3, 384→4, 512→5). `assertSafePayload()` menolak Privileged, image di luar allowlist, mem≠swap, tanpa tmpfs/securityopt, bind di luar `/srv/paas/tenants/{id}/` (root dari `config/paas.php tenant_root`, env `PAAS_TENANT_ROOT`). Bug diperbaiki: status sukses diperiksa dari daftar eksplisit (304 start/stop & 404 delete-flow tidak lagi ikut throw). Verifikasi: `DockerProxyClientTest` 8 test (Http::fake) + **siklus manual nyata di LOQ** lewat proxy Podman dev: network `tenant_999_net` `/28` dibuat, container tenant 8.3 `healthy`, stats 34,3 MB, stop/remove/network-remove bersih tanpa sisa. Probe HTTP langsung ke IP container gagal route dari `paas_docker_net` — health check dialihkan lewat Caddy (gotcha baru). Suite **56 lulus**, Pint PASS 84 files. | `app/Services/Docker/{DockerProxyClient,Exceptions/DockerProxyException}.php`, `config/paas.php`, `tests/Feature/DockerProxyClientTest.php`, `HANDOFF.md` | Builder container untuk composer/vite (Fase 1G) butuh jalur create non-tenant di client ini (image allowlist khusus builder + bind release dir) — rancang saat 1G, jangan longgarkan validator tenant. Berikutnya: Stage 1F `CaddyRouteManager`. |
| 2026-12-23 | #30 | **Stage 1F selesai.** `CaddyRouteManager` (Admin API; pola benar `GET /config` → ganti routes → `POST /load`, disisipkan sebelum catch-all): `registerTenantRoute` (pasang `paas_caddy` ke network tenant via Docker client + reverse-proxy `{slug}.gilanglab.web.id` → `tenant_{id}_app:8080`), `registerSuspendedRoute` (static 503), `removeTenantRoute` (hapus route + disconnect Caddy), `registerCustomDomainRoute`, `listHosts`, `CaddyAdminException`. `DockerProxyClient` +`connectContainerToNetwork` (409 idempotent) & `disconnectContainerFromNetwork` (POST; 500 "not connected" Podman diperlakukan sukses); `config/paas.php caddy_container_name`. Tiga jebakan Caddy/Podman terbukti & diperbaiki di siklus manual (PUT 409, POST-array unmarshal, disconnect DELETE 405) — lihat gotcha baru. **Siklus manual nyata di LOQ:** stack infra dev naik; tenant uji `manual-999` dibuat lewat proxy; route terdaftar; `paas_caddy` terpasang ke `tenant_999_net`; `curl -H 'Host: manual-999.gilanglab.web.id' 127.0.0.1:8088` → **`{"ok":true,"php":"8.3"}`** (setelah label SELinux folder manual; di Docker produksi tidak berlaku); **route bertahan setelah `podman restart paas_caddy`** (autosave `--resume`); teardown bersih (route hilang → catch-all 404, container/network/Caddy-attachment bersih). Suite **64 lulus**, Pint PASS 87 files. | `app/Services/Caddy/{CaddyRouteManager,Exceptions/CaddyAdminException}.php`, `app/Services/Docker/DockerProxyClient.php`, `config/paas.php`, `tests/Feature/{CaddyRouteManagerTest,DockerProxyClientTest}.php`, `HANDOFF.md` | Rekonsiliasi route dari DB saat portal boot belum dibuat (masuk Stage 1I deploy portal; route saat ini hanya dari registrasi deploy). Berikutnya: Stage 1G pipeline deploy. |
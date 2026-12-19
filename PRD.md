# PRD — GilangLab Hosting (Mini-PaaS Laravel Self-Hosted)

- **Pemilik Produk:** Gilang Akbar Hadikosyah
- **Status Dokumen:** Draft Final v1.0 (Single Source of Truth)
- **Target Rilis:** 2026-12 / Awal 2027
- **Nama Platform:** GilangLab Hosting
- **Domain Dasar:** `gilanglab.web.id` (Panel: `panel.gilanglab.web.id`, Subdomain klien: `{slug}.gilanglab.web.id`)
- **Repositori Lokal Dev:** Lenovo LOQ 15IRX9 — Fedora Linux 45 (Podman + `podman-compose`)
- **Server Produksi:** Asus VivoBook 14 X441MA (`hadikosyah-VivoBook-14-ASUS-Laptop-X441MAR-X441MA`, LAN `192.168.1.25`, Docker Engine + Docker Compose)

---

## 1. Latar Belakang & Masalah

Ada rekan/klien yang ingin menitipkan hosting aplikasi Laravel di server laptop rumahan milik pemilik. Pendekatan manual (meminta source code mentah lalu meng-upload dan mengelola secara manual) memiliki tiga masalah:
1. Risiko privasi/kepercayaan karena klien harus menyerahkan source code mentah.
2. Klien tidak bisa mengelola aplikasi sendiri (update kode, ubah `.env`, cek log error, restart, atur domain).
3. Beban operasional pemilik meningkat setiap kali ada pembaruan kecil dari klien.

**Solusi:** Membangun web **Mini-PaaS khusus Laravel** yang ringan, di mana klien dapat memilih paket langganan, menautkan repository Git (public/private), memicu auto-deploy ke container Docker terisolasi, menyambungkan custom domain, dan mengelola aplikasi dari dashboard ringkas bergaya modern ala cPanel—tanpa mengorbankan stabilitas server RAM `3,6 GiB` berbasis HDD.

---

## 2. Tujuan & Non-Tujuan

### Tujuan (In-Scope)
- Klien dapat mendaftar, memilih paket langganan, dan melihat status/kuota aktif.
- Auto-provisioning container Laravel terisolasi (PHP 8.3 atau 8.4) + 1 database MariaDB terisolasi per project dari link repository Git.
- Auto-deploy via GitHub Webhook pada setiap `git push` ke branch yang ditentukan (dengan antrean serial 1 job).
- Dashboard klien ringkas: editor `.env` terenkripsi, live/tail log deploy & `laravel.log`, kredensial DB, tombol Deploy/Restart/Stop/Rollback, dan File Manager terisolasi (opsional on-demand di Fase 3).
- Routing domain otomatis: subdomain level-1 `{slug}.gilanglab.web.id` dan dukungan custom domain milik klien sendiri via reverse proxy Caddy di belakang Cloudflare Tunnel.
- Isolasi ketat antar-klien serta pemisahan penuh dari sistem host, Tailscale, `katiber_app`, `katiber_db`, `portainer`, dan Web Console `9090`.

### Non-Tujuan (Out-of-Scope)
- **Tidak** membangun mail server (SMTP/IMAP), DNS authoritative server, atau FTP tradisional.
- **Tidak** memasang panel berat *all-in-one* seperti Coolify atau Dokploy (karena keterbatasan RAM `3,6 GiB` + HDD).
- **Tidak** memberi akses SSH langsung ke OS host bagi klien.
- **Tidak** menjamin SLA enterprise 99,9% (server rumahan bergantung pada listrik & ISP; target audiens adalah project kuliah, portofolio, dan UMKM skala kecil).
- **Tidak** mendukung multi-bahasa runtime selain Laravel/PHP di MVP (ekspansi Node/Python baru dievaluasi setelah upgrade RAM).

---

## 3. Profil Infrastruktur & Batasan Keras Server

### Kondisi Server Aktual (Baseline Desember 2026)
| Komponen | Kondisi Saat Ini | Kebijakan di Proyek Ini |
|---|---|---|
| **RAM Fisik** | `3,6 GiB` total (`3,647 GiB` di Docker) | `open-webui` dimatikan (`restart=no`) -> sisa tersedia `~3,1–3,2 GiB` |
| **Swap** | `/swapfile` `4,0 GiB` di HDD (`/dev/sda2`), terpakai `503,7 MiB`, prio `-1` | Wajib tambah **zram** prioritas tinggi agar tidak thrashing ke HDD |
| **Storage** | `/dev/sda2` `916 GiB`, terpakai `36 GiB` (`5%`), kosong **`834 GiB`** | Sangat lega; bottleneck utama adalah **IOPS HDD**, bukan kapasitas |
| **`katiber_app`** | `katiber-app:custom`, `0.0.0.0:8081->8080`, `154 MiB` RAM (healthy) | Hardening ke `127.0.0.1:8081:8080`, limit RAM `384m`; **basis image template klien** |
| **`katiber_db`** | `mariadb:10.11`, `127.0.0.1:3306->3306`, `48,55 MiB` RAM | Limit RAM `256m`; **dilarang dibagi/diakses oleh klien** |
| **`portainer`** | `0.0.0.0:9000->9000`, `71,85 MiB` RAM | Hardening ke `127.0.0.1:9000:9000` (akses via Tailscale/SSH tunnel), matikan saat idle |
| **`open-webui`** | `Exited (137)` (sebelumnya `1,023 GiB` RAM & `8,02%` CPU) | Biarkan mati (`restart=no`) sampai RAM ditambah |
| **Cockpit Console** | `https://192.168.1.25:9090/` | Tetap LAN/Tailscale only; blokir dari Docker network klien & Cloudflare Tunnel |
| **Cloudflare Tunnel** | `/etc/cloudflared/config.yml` (service aktif `cloudflared`) | Tambah ingress ke Caddy `http://127.0.0.1:8088` untuk panel & domain klien |

### Alokasi Anggaran RAM (Tanpa Overcommit Berat)
Total kapasitas: `~3,735 MiB` (`3,647 GiB`).

| Lapisan | Estimasi Aktual | Batas Maksimum (`--memory`) | Catatan |
|---|---|---|---|
| **OS Host + daemon** (kernel, SSH, `cloudflared`, `tailscaled`, Docker) | `~450 MiB` | — | Sisakan buffer terpisah |
| **`katiber_app` + `katiber_db`** | `~203 MiB` | `384 MiB` + `256 MiB` | Produksi eksisting |
| **`portainer`** | `0 MiB` (idle) | `128 MiB` (bila nyala) | Dimatikan saat tidak dipakai |
| **Caddy Reverse Proxy** | `~40 MiB` | `96 MiB` | Single entry HTTP `:8088` |
| **Docker Socket Proxy** | `~20 MiB` | `64 MiB` | Pembatas API Docker |
| **Portal Laravel + Queue Worker (`1` proc)** | `~140 MiB` | `320 MiB` | Queue driver `database` (tanpa Redis) |
| **Shared MariaDB Tenant** (`paas_shared_db`) | `~80 MiB` | `256 MiB` | Tuned hemat RAM (`buffer_pool=64M`) |
| **Headroom OS / Page Cache wajib** | `~500 MiB` | — | Anti OOM & anti swap HDD |
| **Kapasitas Bersih untuk Tenant** | **`~2,200 MiB`** | — | **Aman untuk 4–6 project aktif** |

---

## 4. Rancangan Paket Langganan (MVP)

| Parameter | Starter | Standard | Pro (Terbatas) |
|---|---|---|---|
| **Limit RAM Container** | `256 MB` | `384 MB` | `512 MB` |
| **Limit CPU** | `0.5 vCPU` | `0.75 vCPU` | `1.0 vCPU` |
| **Kuota Disk** (kode + `storage` + DB) | `2 GB` | `5 GB` | `10 GB` |
| **PHP-FPM `pm.max_children`** | `3` (`ondemand`) | `4` (`ondemand`) | `5` (`ondemand`) |
| **Jumlah Project Laravel** | `1` | `1` | `1` |
| **Database MariaDB** | `1` DB terisolasi | `1` DB terisolasi | `1` DB terisolasi |
| **Subdomain Gratis** | `{slug}.gilanglab.web.id` | `{slug}.gilanglab.web.id` | `{slug}.gilanglab.web.id` |
| **Custom Domain Sendiri** | Tidak | Ya (1 domain) | Ya (hingga 2 domain) |
| **Auto-Deploy GitHub Webhook** | Manual / Ya (opsional) | Ya | Ya |
| **Auto-Backup ke Cloudflare R2** | Mingguan (DB) | Harian (DB) | Harian (DB + storage) |
| **Kapasitas Slot Aman Server** | Maks. 6 slot (campur) | Maks. 5 slot | Maks. 4 slot |

*Catatan:* Di Fase 1, harga ditampilkan di UI sebagai katalog dan aktivasi langganan dilakukan via konfirmasi manual admin (transfer/QRIS -> admin klik "Aktifkan Paket"). Integrasi payment gateway otomatis masuk Fase 3.

---

## 5. Arsitektur Teknis & Topologi Jaringan

```
Internet (HTTPS)
   │
   ▼
Cloudflare Edge (TLS + WAF + Universal SSL / Cloudflare for SaaS)
   │  Tunnel (cloudflared)
   ▼
[Host: 127.0.0.1:8088] ──► Caddy (paas_caddy, auto_https off)
                              ├── panel.gilanglab.web.id ──► paas_portal (Laravel 12/13)
                              ├── {slug}.gilanglab.web.id ──► tenant_{id}_app:8080 (via tenant_{id}_net)
                              └── tokoklien.com           ──► tenant_{id}_app:8080 (via tenant_{id}_net)

Kontrol Internal (TIDAK dapat diakses tenant):
  paas_portal + paas_worker (queue:work, concurrency=1)
     ├── [paas_ctrl]       ──► caddy:2019 (Admin API untuk route dinamis)
     ├── [paas_docker_net] ──► docker_socket_proxy:2375 ──► /var/run/docker.sock (host, read-only)
     └── [paas_db_net]     ──► paas_shared_db (MariaDB 10.11, internal: true)

Isolasi Tenant (per project):
  tenant_{id}_app ──► tenant_{id}_net (hanya terhubung ke Caddy)
                  ──► paas_db_net     (internal: true, ICC=false, akses hanya DB milik tenant)
                  ──► volume bind: /srv/paas/tenants/{id}/{current,shared}
```

### Stack Aplikasi Portal (`paas_portal`)
- **Backend:** Laravel 12/13 (PHP 8.3/8.4), Eloquent ORM, Queue driver `database` (1 worker serial `concurrency=1`).
- **Frontend:** Blade + Tailwind CSS + DaisyUI + Alpine.js (ringan, tanpa SPA framework berat).
- **Database Portal:** MariaDB 10.11 (`paas_shared_db`, skema terpisah `paas_system`, user khusus yang tidak bisa diakses tenant).
- **Reverse Proxy:** Caddy 2 Alpine (config reload tanpa downtime via Admin API internal atau reload snippet).
- **Docker Orchestration:** `tecnativa/docker-socket-proxy` (hanya izinkan endpoint `CONTAINERS`, `IMAGES`, `NETWORKS`, `VOLUMES`, `POST=1`, `INFO=1`; **blokir** `PRIVILEGED`, `EXEC` terbuka ke host, `SWARM`, `SECRETS`, `AUTH`).
- **Template Container Klien:** Custom image berbasis `katiber-app:custom` (2 varian tag: `gilanglab/laravel-tenant:8.3` dan `gilanglab/laravel-tenant:8.4`) dengan:
  - Non-root user (`uid 1000` / `www-data`).
  - PHP-FPM `pm = ondemand`, `pm.process_idle_timeout = 10s`, `opcache.enable = 1`, `memory_limit = 128M`.
  - Extension standar Laravel: `pdo_mysql`, `mbstring`, `xml`, `curl`, `zip`, `gd`, `intl`, `bcmath`, `exif`.
  - `TrustProxies` terdokumentasi di panduan klien (`X-Forwarded-Proto: https`).
  - Resource limits wajib: `--memory`, `--memory-swap` (= `--memory` agar tidak nyedot swap HDD), `--cpus`, `--pids-limit=100`, `--security-opt=no-new-privileges:true`, `--restart=unless-stopped`.

---

## 6. Spesifikasi Fitur & Alur Kunci

### 6.1 Manajemen Akun, Paket & Kuota
- Register/Login/Logout/Reset password; role `admin` dan `client`.
- Katalog paket (`Starter`, `Standard`, `Pro`) + halaman permintaan langganan (`pending`).
- Panel Admin: menyetujui/mengaktifkan langganan, memperpanjang `expires_at`, meng-suspend project (auto-stop container + tampilkan halaman *Suspended* di Caddy), dan memantau kapasitas total slot RAM yang sudah dialokasikan vs sisa aman server.

### 6.2 Provisioning Project dari Git (Public & Private)
1. Klien mengisi: Nama Project, Subdomain `slug` (validasi unik + blacklist `reserved_slugs`: `panel`, `admin`, `api`, `www`, `mail`, `ai`, `katiber`, `db`, `ssh`, `ftp`, `status`, `ns1`, `ns2`), versi PHP (`8.3` atau `8.4`), URL Git (`https://...` atau `git@github.com:...`), Branch (`main`/`master`).
2. Jika repo **private**, sistem membuat pasangan kunci SSH `ed25519` unik per project (`deploy_key_public` ditampilkan untuk ditempel ke GitHub *Deploy Keys* read-only; `deploy_key_private_encrypted` disimpan terenkripsi dengan `APP_KEY`).
3. Sistem memvalidasi bahwa kuota slot RAM server masih mencukupi sebelum menerima status aktif.
4. Sistem men-generate database MariaDB unik (`tenant_{id}_{rand4}`), user unik (`u_{id}_{rand4}`), dan password acak 24 karakter (`encrypted`).
5. Klien mengatur `.env` (template awal otomatis terisi `APP_URL`, `DB_HOST=paas_shared_db`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, dan `APP_KEY` ter-generate otomatis).

### 6.3 Pipeline Auto-Deploy (Anti-Thrashing HDD)
Seluruh deploy dieksekusi oleh **1 queue worker serial** (`queue:work --queue=deploys --tries=1 --timeout=600`):
1. Ambil lock per project (`Atomic Lock`) agar dua push bersamaan tidak tabrakan.
2. Buat folder rilis baru: `/srv/paas/tenants/{id}/releases/{YYYYMMDDHHmmss}`.
3. `git clone --depth 1 --branch {branch}` (dengan SSH deploy key temporary permission `0600` yang langsung dihapus setelah selesai) + validasi ada file `artisan` dan `composer.json`.
4. Symlink shared persistent assets: `.env` dan `storage/` (struktur `app/public`, `framework/{cache,sessions,views}`, `logs`).
5. Instalasi dependensi backend via container helper sementara (`--rm --memory=512m --cpus=0.75`):
   - `nice -n 19 ionice -c3 composer install --no-dev --optimize-autoloader --prefer-dist --no-interaction`
6. Strategi aset frontend (Vite/NPM):
   - **Jalur utama (direkomendasikan):** Cek apakah `public/build/manifest.json` sudah ada di repo (dari commit lokal atau GitHub Actions). Jika ada, **lewati `npm run build`**.
   - **Jalur fallback:** Jika `package.json` ada dan `public/build` tidak ada, jalankan `node:22-alpine` (`--rm --memory=512m --cpus=0.75`, `nice -n 19 ionice -c3`) untuk `npm ci && npm run build`, lalu container langsung dibuang.
7. Jalankan `php artisan migrate --force` (opsional toggle di dashboard) + `php artisan config:cache route:cache view:cache` + `php artisan storage:link`.
8. Switch atomic symlink `current -> releases/{YYYYMMDDHHmmss}`, buat/recreate/restart container `tenant_{id}_app` via Docker Socket Proxy, daftarkan route ke Caddy, lakukan HTTP health check (timeout 15 detik).
9. Jika health check **gagal**: auto-rollback symlink `current` ke rilis sebelumnya, catat status `failed`, dan simpan seluruh stdout/stderr ke `/srv/paas/logs/deploys/{deployment_id}.log`.
10. Jika **sukses**: bersihkan rilis lama (sisakan maks. 2 rilis terakhir di luar `current`).

### 6.4 GitHub Webhook
- Endpoint: `POST /webhooks/github/{project:slug}`
- Validasi wajib header `X-Hub-Signature-256` menggunakan HMAC-SHA256 dengan `webhook_secret_encrypted` unik per project.
- Filter event: hanya proses `push` ke branch yang cocok dengan `projects.git_branch`.
- Langsung return `202 Accepted` dan lempar job ke antrean `deploys`.

### 6.5 Subdomain & Custom Domain
- **Subdomain otomatis (`{slug}.gilanglab.web.id`):** Gunakan wildcard level-1 agar **Cloudflare Universal SSL gratis** langsung berlaku tanpa perlu Advanced Certificate Manager (ACM). Cukup 1 rule wildcard DNS & ingress di `cloudflared` menuju `http://127.0.0.1:8088`.
- **Custom domain klien (mis. `tokoklien.com`):**
  - Klien memasukkan domain di dashboard -> sistem membuat `verification_token` TXT `_gilanglab-verify.tokoklien.com`.
  - **Alur MVP (Fase 2A):** Setelah verifikasi TXT sukses, admin/otomasi menambahkan hostname ke tunnel/Cloudflare for SaaS Custom Hostnames (fallback origin `cname.gilanglab.web.id`, klien cukup arahkan `CNAME` ke `cname.gilanglab.web.id`—cek batas & syarat tier gratis Cloudflare for SaaS saat implementasi).
  - Caddy hanya menambahkan domain ke config route **setelah** status domain `active` agar tidak bisa membajak domain klien lain (anti domain-hijacking).

### 6.6 Dashboard "Ala cPanel" Ringkas
- **Overview Project:** Status container (running/stopped/building), RAM & CPU real-time (via Docker Socket Proxy `/stats?stream=false`), pemakaian disk folder project (cached per 15 menit via cron `du -sb`, bukan real-time setiap page load agar HDD aman), URL aktif, tombol `Deploy`, `Restart`, `Stop`.
- **Tab Deployments & Logs:** Riwayat commit SHA, status, durasi, tombol `Rollback` ke rilis sebelumnya yang masih ada, serta viewer log build + tail 200 baris terakhir `storage/logs/laravel.log` (polling tiap 3 detik saat build aktif; tanpa WebSocket daemon berat).
- **Tab Environment (`.env`):** Form key-value & raw editor terenkripsi. Perubahan disimpan dan menawarkan tombol "Simpan & Restart Container". Validasi larang klien mengubah variabel infra terkunci (`DB_HOST`, dll. hanya peringatan atau locked mode opsional).
- **Tab Database:** Menampilkan host internal, nama DB, username, password (reveal toggle/copy), serta tombol export dump `.sql` (trigger `mysqldump` on-demand, di-stream download lalu hapus file temp). Di Fase 3 opsional tempel Adminer internal terproteksi auth.
- **Tab Domains:** Kelola subdomain, tambah custom domain, cek status DNS TXT/CNAME, pilih domain primary.
- **Tab File Manager (Fase 3):** Container `filebrowser` *ephemeral* (atau on-demand dengan idle timeout 15 menit) yang hanya me-mount folder `shared/storage/app` atau workspace klien secara terisolasi.

### 6.7 Backup Otomatis (Cloudflare R2)
- Cron harian pukul `03:00 WIB` (saat server idle) menjalankan `mysqldump --single-transaction` per database tenant + kompresi `gzip`.
- Upload ke bucket Cloudflare R2 (kompatibel S3, kuota gratis 10 GB-bulan) dengan retensi 7–14 hari; fail-safe bila kredensial belum diisi (simpan lokal sementara di `/srv/paas/backups` + alert log admin).

---

## 7. Skema Basis Data Portal (`paas_system`)

| Tabel | Kolom Utama | Catatan |
|---|---|---|
| `users` | `id`, `name`, `email` (uniq), `password`, `role` (`admin`/`client`), `status`, timestamps | Standard Laravel auth |
| `plans` | `id`, `slug` (uniq), `name`, `price_monthly_idr`, `ram_limit_mb`, `cpu_limit`, `disk_quota_mb`, `max_projects`, `allow_custom_domain`, `allow_webhook`, `is_active`, timestamps | Seed awal: Starter, Standard, Pro |
| `subscriptions` | `id`, `user_id` FK, `plan_id` FK, `status` (`pending`/`active`/`past_due`/`suspended`/`cancelled`), `started_at`, `expires_at`, `payment_ref`, timestamps | Cek kuota aktif |
| `projects` | `id`, `user_id` FK, `subscription_id` FK, `name`, `slug` (uniq), `php_version` (`8.3`/`8.4`), `git_repo_url`, `git_branch`, `is_private_repo`, `deploy_key_public`, `deploy_key_private_encrypted`, `webhook_secret_encrypted`, `container_name` (uniq), `network_name` (uniq), `db_name` (uniq), `db_user` (uniq), `db_password_encrypted`, `env_encrypted`, `active_release_id` nullable, `disk_used_mb`, `status` (`draft`/`building`/`running`/`stopped`/`failed`/`suspended`), `last_deployed_at`, timestamps | Entitas inti |
| `project_domains` | `id`, `project_id` FK, `domain` (uniq), `type` (`subdomain`/`custom`), `verification_token`, `cf_hostname_id` nullable, `status` (`pending_dns`/`verifying`/`active`/`failed`), `is_primary`, timestamps | Mencegah domain ganda/hijack |
| `deployments` | `id`, `project_id` FK, `triggered_by` (`manual`/`webhook`/`rollback`), `commit_sha`, `commit_message`, `release_path`, `status` (`queued`/`running`/`success`/`failed`/`rolled_back`), `log_path`, `exit_code`, `started_at`, `finished_at`, timestamps | Riwayat & rollback |
| `backups` | `id`, `project_id` FK, `type` (`db`/`files`), `storage_driver` (`local`/`r2`), `object_key`, `size_bytes`, `status`, `created_at` | Log backup |
| `audit_logs` | `id`, `user_id` FK nullable, `project_id` FK nullable, `action`, `metadata_json`, `ip_address`, `created_at` | Jejak aksi sensitif |
| *Laravel built-in* | `jobs`, `failed_jobs`, `sessions`, `cache`, `cache_locks` | Queue + atomic lock tanpa Redis |

---

## 8. Architectural Decision Records (ADR) & Aturan Keamanan Wajib

- **ADR-01 — Custom Mini-PaaS vs Coolify/Dokploy:** Dipilih custom Laravel ringan karena overhead panel *all-in-one* terlalu besar untuk RAM `3,6 GiB` + HDD.
- **ADR-02 — Tanpa Redis untuk MVP:** Queue, cache, session, dan atomic deploy lock memakai driver `database` di MariaDB untuk menghemat container dan `~30–50 MiB` RAM.
- **ADR-03 — Single Shared MariaDB Tenant:** Tidak membuat 1 container DB per klien; cukup 1 `paas_shared_db` dengan grant privilege ketat per database + user unik. Menghemat `~50–80 MiB` per klien.
- **ADR-04 — Dilarang Mount `/var/run/docker.sock` ke `paas_portal`:** Semua orkestrasi wajib melewati `tecnativa/docker-socket-proxy` di network internal `paas_docker_net`.
- **ADR-05 — Isolasi Jaringan Host (`DOCKER-USER` firewall):** Aturan `iptables` di chain `DOCKER-USER` wajib memblokir subnet container klien dari mengakses `192.168.1.0/24` (LAN rumah), `100.64.0.0/10` (Tailscale), dan port host sensitif (`22`, `3306`, `9000`, `9090`).
- **ADR-06 — Wildcard Subdomain Level-1:** Wajib pakai `{slug}.gilanglab.web.id` (bukan `*.app.gilanglab.web.id`) agar Cloudflare Universal SSL gratis berfungsi tanpa ACM.
- **ADR-07 — `git` & Shell Command Safety:** Seluruh parameter dari user (`slug`, `git_repo_url`, `git_branch`, `domain`) wajib divalidasi regex ketat (allowlist) dan dieksekusi dengan Symfony `Process` berbasis array argumen (tanpa string interpolation shell mentah) untuk mencegah *Command Injection*. Validasi URL Git hanya izinkan skema `https://` atau `git@github.com:`/`git@gitlab.com:` (blokir `file://`, `ext::`, dan IP private/loopback untuk mencegah SSRF).
- **ADR-08 — `--memory-swap` = `--memory`:** Setiap container klien diset agar tidak bebas memakan `/swapfile` HDD saat terjadi memory leak.
- **ADR-09 — Dev Parity (Podman vs Docker):** Pengembangan lokal di Lenovo LOQ (Fedora 45) menggunakan Podman/`podman-compose`, sedangkan produksi di VivoBook menggunakan Docker Engine/`docker compose`. Simpan spesifikasi stack tetap standar OCI/Compose v3 tanpa fitur spesifik satu engine.

---

## 9. Boundary Layanan Internal (Service Classes Laravel)

- `App\Services\Docker\DockerProxyClient` — wrapper HTTP ke `docker_socket_proxy` (create/start/stop/remove container, create/delete network, fetch stats non-stream, inspect health, jalankan container builder ephemeral).
- `App\Services\Caddy\CaddyRouteManager` — generate konfigurasi Caddy & reload atomik via Admin API (`caddy:2019`) untuk subdomain, custom domain, dan halaman *Suspended*.
- `App\Services\Database\TenantDatabaseProvisioner` — buat/hapus database & user MariaDB di `paas_shared_db`, rotasi password, export `mysqldump` ter-stream.
- `App\Services\Deploy\GitDeployService` — generate SSH Deploy Key `ed25519`, clone/pull aman, symlink release atomik, jalankan composer/vite fallback, artisan migrate/cache, health check, dan auto-rollback.
- `App\Services\Domain\DomainVerificationService` — cek DNS TXT/CNAME + integrasi opsional API Cloudflare for SaaS Custom Hostnames.
- `App\Services\Backup\R2BackupService` — dump DB, gzip, upload S3-compatible ke Cloudflare R2, terapkan retensi.

---

## 10. Roadmap Implementasi & Kriteria Selesai (DoD)

### Fase 0 — Hardening & Optimasi Server (Di VivoBook 14)
- [ ] Pastikan `open-webui` berstatus `restart=no` dan mati.
- [ ] Aktifkan **zram** swap (1–2 GiB, kompresi `zstd`, prioritas `100` di atas `/swapfile` `-1`).
- [ ] Ubah port binding `katiber_app` ke `127.0.0.1:8081:8080` & `portainer` ke `127.0.0.1:9000:9000`; set `--memory` & `--cpus` pada `katiber_app` (`384m`) dan `katiber_db` (`256m`).
- [ ] Pasang rule `DOCKER-USER` pemblokir akses container tenant ke LAN/Tailscale/port host sensitif.
- [ ] Siapkan stack infra dasar `/srv/paas/infra/compose.yaml` (`caddy`, `docker_socket_proxy`, `paas_shared_db`) dan image template `gilanglab/laravel-tenant:8.3` & `8.4`.
- **DoD:** `free -h` menunjukkan RAM available `~3,1 GiB`, `katiberlsmacut.my.id` tetap 200 OK, dan container dummy uji coba gagal ping/curl ke `192.168.1.25:9090` & `127.0.0.1:3306`.

### Fase 1 — MVP Portal & Deploy Manual (Dev di Lenovo LOQ -> Deploy VivoBook)
- [ ] Project Laravel `paas_portal`, auth, role admin/client, migrasi & seeder tabel `plans` (`Starter`, `Standard`, `Pro`).
- [ ] Alur langganan manual (request -> approval admin) + indikator slot RAM server.
- [ ] CRUD Project + validasi `slug` + auto-generate DB MariaDB terisolasi + editor `.env` terenkripsi.
- [ ] Queue worker `deploys` (serial `1` proc): clone Git public -> build composer -> atomic symlink -> spawn container -> register route `{slug}.gilanglab.web.id` di Caddy.
- [ ] Dashboard dasar: status container, RAM/CPU (`stats`), log deploy (polling), tombol Restart/Stop/Deploy.
- **DoD:** 1 project Laravel uji coba dari repo GitHub public berhasil ter-deploy dan aktif di `{slug}.gilanglab.web.id` dengan RAM container terbatasi `256m`, terisolasi dari `katiber_db`.

### Fase 2 — Otomasi Git Private, Webhook, Custom Domain & Rollback
- [ ] SSH Deploy Key generator (`ed25519`) untuk repo Git private.
- [ ] Endpoint GitHub Webhook (`X-Hub-Signature-256`) -> auto-trigger queue deploy.
- [ ] Fitur verifikasi TXT & koneksi Custom Domain (CNAME + opsional Cloudflare for SaaS API).
- [ ] Fallback container builder Node (`node:22-alpine`, `nice`/`ionice`, limit `512m`) saat `public/build` absen.
- [ ] Tombol Rollback 1-klik ke rilis sebelumnya + tail `laravel.log` di dashboard + tracking kuota disk harian.
- **DoD:** `git push` ke repo private otomatis men-deploy versi baru tanpa downtime lama, custom domain klien terbuka via HTTPS, dan rollback mengembalikan versi lama dalam `< 15 detik`.

### Fase 3 — Operasional & Komersialisasi Ringan
- [ ] Auto-backup harian `mysqldump` ke Cloudflare R2 + notifikasi Telegram bila deploy/backup gagal.
- [ ] File Manager on-demand terisolasi (auto-stop saat idle) + export dump DB dari dashboard.
- [ ] Integrasi payment gateway (Midtrans/Tripay/Mayar) & auto-suspend saat langganan lewat jatuh tempo.
- [ ] Halaman monitoring admin terpadu (status semua container, disk, swap, riwayat audit log).
- **DoD:** Backup rutin terunggah ke R2, uji restore sukses, dan langganan expired otomatis men-suspend container serta menampilkan halaman *Suspended* di Caddy.
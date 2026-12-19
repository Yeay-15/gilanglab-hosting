# HANDOFF — GilangLab Hosting (Mini-PaaS Laravel Self-Hosted)

> Single Source of Truth lintas sesi pengembangan. Baca file ini **sebelum** menyentuh apa pun, update **sebelum** sesi berakhir.

## 1. Header & Snapshot Status

| Item | Nilai |
|---|---|
| **Tanggal update terakhir** | 2026-12-19 (sesi #8) |
| **Fase aktif** | Fase 0 — audit baseline VivoBook selesai (read-only); **belum ada perubahan di server**. Di sisi dev: skeleton Laravel 13 sudah ter-commit (awal Fase 1). |
| **Status keseluruhan** | **~0% fitur.** Repo git sudah ada (`main`, 3 commit, terakhir `eb89109`) berisi skeleton Laravel bawaan + `PRD.md` + `HANDOFF.md`. Skeleton sudah divalidasi di PHP 8.3.38 (2 test lulus). Audit baseline VivoBook selesai 2026-12-19 (utama 18:37 WIB + lanjutan, read-only). Belum ada kode domain, infra, maupun perubahan di server produksi. |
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
├── app/            Http/Controllers/Controller.php, Models/User.php, Providers/AppServiceProvider.php
├── bootstrap/      app.php, providers.php
├── config/         app, auth, cache, database, filesystems, logging, mail, queue, services, session
├── database/       migrations: users, cache, jobs (3 bawaan) · factories/UserFactory · seeders/DatabaseSeeder
├── public/         index.php, .htaccess, favicon.ico, robots.txt
├── resources/      css/app.css, js/app.js, views/welcome.blade.php
├── routes/         web.php, console.php
├── storage/        hanya placeholder .gitignore
└── tests/          TestCase, Feature/ExampleTest, Unit/ExampleTest
```

**Ada di disk tapi tidak ter-track (di-ignore):** `.env`, `vendor/`, `node_modules/`.

**`compose.yaml` (dev, root):** `app` (`localhost/laravel-php83:latest`, `php artisan serve` port `8083:8000`, bind mount `.:/var/www/html:z`), `vite` (`node:22-alpine`, `5173`), `db` (`mariadb:10.11`, root/root, port `3308:3306`, volume `db_data`).

**`AGENTS.md` / `CLAUDE.md`:** identik (1.446 byte), berisi panduan setup Laravel Boost. Belum ada keputusan memasang Boost; belum terverifikasi apakah `laravel/boost` ada di `composer.json`.

**Belum ada:** model/migrasi domain (`plans`, `subscriptions`, `projects`, dst.), auth UI & role, `app/Services/*`, `infra/`, `images/tenant/`, `docs/`, CI.

**Terverifikasi (2026-12-19):** image lokal `localhost/laravel-php83:latest` ada (PHP `8.3.38`); `composer check-platform-reqs` sukses semua; `composer validate` valid; `php artisan test` = 2 test lulus (`Tests\Unit\ExampleTest`, `Tests\Feature\ExampleTest`, keluaran bergaya Pest). Diff `composer.lock` di `eb89109` hanya `content-hash` dan `platform-overrides` (tidak ada paket berubah versi).

**Belum terverifikasi:** isi `package.json` (Tailwind/DaisyUI/Alpine belum tentu terpasang), isi `.env`, apakah Pint terpasang, apakah stack dev `podman-compose up` (termasuk `mariadb:10.11` pada volume `db_data` lama) berjalan normal.

**Lingkungan lokal:** PHP CLI host `8.5.13` (hanya untuk tooling); validasi dan test dijalankan di container PHP 8.3 sesuai target. Platform Composer dikunci ke `8.3.0`.

**Struktur target (rencana, belum ada):**

```
infra/            # compose.yaml PRODUKSI (caddy, docker_socket_proxy, paas_shared_db), caddy/, mariadb/, firewall/
images/tenant/    # Dockerfile gilanglab/laravel-tenant (8.3, 8.4)
docs/             # panduan klien (TrustProxies, dll.)
app/Services/     # Docker, Caddy, Database, Deploy, Domain, Backup (lihat PRD bag. 9)
```

---

## 5. Status Progres Per Fase

Semua `[ ]`: tidak ada bukti di repo bahwa item apa pun selesai. Item server Fase 0 harus **diverifikasi langsung di VivoBook** sebelum dicentang.

### Fase 0 — Hardening & Optimasi Server (VivoBook)
- [x] `open-webui` `restart=no` dan mati *(terverifikasi 2026-12-19: `restart=no`, `Exited (137)`)*
- [x] zram aktif (1–2 GiB, `zstd`, prio `100` > `/swapfile` `-1`) *(terverifikasi 2026-12-19: `/dev/zram0` `1024M`, `zstd`, prio `100`, swap total `5,0Gi`; persistensi setelah reboot belum diuji, lihat Next Action #2)*
- [x] `katiber_app` → `127.0.0.1:8081:8080` + limit `384m` *(terverifikasi 2026-12-19: `docker ps` menampilkan `127.0.0.1:8081->8080/tcp`, `Memory` = `402653184`, status `healthy`, `http://127.0.0.1:8081` dan `https://katiberlsmacut.my.id` = 200)*
- [ ] `katiber_db` limit `256m` *(lewat stack Portainer; belum)*
- [ ] `portainer` → `127.0.0.1:9000:9000`, `restart=no` *(belum)*
- [ ] Rule `DOCKER-USER` pemblokir tenant → LAN/Tailscale/port sensitif *(audit: chain kosong dan `INPUT` policy `ACCEPT`; lihat Bagian 7)*
- [ ] `/srv/paas/infra/compose.yaml` (`caddy`, `docker_socket_proxy`, `paas_shared_db`) + image `gilanglab/laravel-tenant:8.3` & `8.4` *(audit: `/srv/paas` belum ada)*
- **DoD:** `free -h` available `~3,1 GiB`; `katiberlsmacut.my.id` 200 OK; container dummy gagal ping/curl ke `192.168.1.25:9090` & `127.0.0.1:3306`.
- **Ukur saat ini (setelah zram aktif):** available `2,8 GiB` (belum memenuhi `~3,1`; zram tidak menambah RAM available, ia mengurangi tekanan swap ke HDD), `katiberlsmacut.my.id` 200 OK (memenuhi), uji isolasi belum dilakukan. Target RAM `~3,1 GiB` perlu dikonfirmasi ulang pemilik setelah portainer dimatikan dan limit container dipasang (Bagian 7).

### Fase 1 — MVP Portal & Deploy Manual (Dev LOQ → Deploy VivoBook)
- [x] Skeleton Laravel 13 ter-commit di root repo (ADR-10)
- [ ] Auth, role admin/client, migrasi domain & seeder `plans`
- [ ] Alur langganan manual + indikator slot RAM
- [ ] CRUD project + validasi slug + auto-provision DB + editor `.env` terenkripsi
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

*(Selesai: init repo `7839c1b`; validasi PHP 8.3 + MariaDB dev `eb89109`; audit baseline VivoBook; zram aktif 2026-12-19.)*

1. **Fase 0a-2: hardening container eksisting (urutan penting, satu container per langkah).**
   Data terkumpul: parameter `docker run` `portainer` dan compose `katiber_app`. **Masih kurang:** isi stack `katiber_db` dari UI Portainer (Stacks → editor; samarkan password). Cek `katiberlsmacut.my.id` = 200 setelah tiap langkah. Simpan cadangan **di luar** folder proyek (folder itu di-bind mount ke container).
   - **a. `katiber_app`: SELESAI 2026-12-19.** Compose diubah (`mem_limit: 384m`, `ports: "127.0.0.1:8081:8080"`, plus newline akhir file) dan `docker compose up -d` tanpa `--build`. Cadangan file asli ada di VivoBook: `~/katiber-app.compose.bak-20261219` (belum disalin ke `infra/server-notes/`). Rollback: kembalikan file backup lalu `docker compose up -d`.
   - **b. `katiber_db`**: tambah `mem_limit: 256m` lewat editor stack Portainer (selagi Portainer masih terjangkau di `:9000`). Cek `innodb_buffer_pool_size` wajar sebelum membatasi. `docker update --memory` hanya sementara sampai stack di-redeploy.
   - **c. `portainer`** (terakhir): `docker stop portainer && docker rm portainer && docker run -d --name portainer --restart=no -p 127.0.0.1:9000:9000 -v /var/run/docker.sock:/var/run/docker.sock -v portainer_data:/data portainer/portainer-ce:latest`. Data aman di volume `portainer_data` (jangan `docker volume rm`). Rollback: perintah sama dengan `--restart=always -p 9000:9000`. Akses selanjutnya lewat SSH tunnel; nyalakan hanya saat perlu.
   **Selesai bila:** `ss -tlnp` menunjukkan `127.0.0.1:8081` dan `127.0.0.1:9000`; `docker inspect -f '{{.HostConfig.Memory}}'` = `402653184` (`katiber_app`) dan `268435456` (`katiber_db`); `portainer` ber-`restart=no`; `katiberlsmacut.my.id` tetap 200; `free -h` available dicatat ulang.

2. **Uji reboot terjadwal (jendela perawatan yang dipilih pemilik).**
   Setelah #1: reboot VivoBook, lalu `swapon --show`, `docker ps`, `ss -tlnp`, `curl -sI https://katiberlsmacut.my.id | head -1`.
   **Selesai bila:** zram aktif lagi dengan prio `100`, `katiber_app`/`katiber_db` naik sendiri dengan limit dan binding baru, `portainer` tetap mati, dan `katiberlsmacut.my.id` 200.

3. **Fase 0b: `infra/compose.yaml` + firewall isolasi tenant.**
   Lokasi: `infra/compose.yaml` (deploy ke `/srv/paas/infra/`, buat `/srv/paas` dengan `sudo`), `infra/firewall/` (persisten via systemd unit). Isi: `paas_caddy` (`:8088`, `auto_https off`), `docker_socket_proxy` (hanya `CONTAINERS`, `IMAGES`, `NETWORKS`, `VOLUMES`, `POST`, `INFO`), `paas_shared_db` (`mariadb:10.11`, `buffer_pool=64M`, `256m`); network `paas_ctrl`, `paas_docker_net`, `paas_db_net` (`internal: true`). Network tenant dialokasikan dari **pool subnet khusus** agar rule firewall hanya mengenai tenant, bukan `katiber_*`/`portainer`. Firewall: `DOCKER-USER` (forward ke LAN/Tailscale) **dan** `INPUT` (sumber = pool tenant, tujuan port host `22`, `9090`, dst.), disusun agar tidak mengganggu `ts-input` Tailscale (ufw inactive, tidak dipakai). Selesaikan dulu ambiguitas `ICC=false`. Harus jalan di Podman lokal (ADR-09).
   **Selesai bila:** `compose up` sukses di LOQ (Podman) dan VivoBook (Docker); container dummy di subnet tenant gagal curl ke `192.168.1.25:9090`, ke gateway bridge `:22`/`:9090`, dan `127.0.0.1:3306`; `katiber_*`, `portainer`, dan Tailscale tidak terpengaruh.

4. **Fase 0c: image tenant `gilanglab/laravel-tenant:8.3` & `:8.4`.**
   Lokasi: `images/tenant/Dockerfile` (+ `php-fpm.conf`, `php.ini`). Basis `katiber-app:custom`; user `www-data` uid 1000; `pm = ondemand`, `pm.process_idle_timeout = 10s`, `opcache.enable=1`, `memory_limit=128M`; ekstensi `pdo_mysql mbstring xml curl zip gd intl bcmath exif`; listen `:8080`.
   **Selesai bila:** kedua tag ter-build dan `docker run --memory=256m --memory-swap=256m …` menyajikan halaman Laravel dummy di `:8080` sebagai non-root.

5. **Fase 1a (paralel, di LOQ): fondasi domain portal.**
   Lokasi: `database/migrations/`, `database/seeders/`, `app/Models/`. Tambah kolom `role`/`status` pada `users`, migrasi `plans`, `subscriptions`, `projects`, `project_domains`, `deployments`, `backups`, `audit_logs` sesuai PRD bag. 7, plus `PlanSeeder` (`Starter`, `Standard`, `Pro`). Tulis feature test untuk seeder dan constraint unik (`slug`, `domain`, `container_name`).
   **Selesai bila:** `php artisan migrate:fresh --seed` sukses di DB `mariadb:10.11` dev, `php artisan test` hijau di container PHP 8.3, skema cocok dengan PRD bag. 7.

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
- **`paas_db_net` "ICC=false":** PRD menyebut `internal: true`, `ICC=false`, sekaligus tenant harus bisa menjangkau DB-nya. `ICC=false` pada bridge yang sama memblokir tenant → `paas_shared_db`. Putuskan di Fase 0b (kemungkinan: `internal: true` saja, isolasi lewat grant per-user DB). Catat keputusan sebagai ADR-10 bila disepakati.
- **Penamaan:** `paas_worker` dan `paas_portal` disebut sebagai container terpisah di topologi; konfirmasi apakah satu image dengan dua command.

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
- **File kredensial tunnel** ada di `~/.cloudflared/<tunnel-id>.json`. Jangan pernah masuk repo; selalu `.gitignore`.
- **`/srv/paas` belum ada** dan `/srv` milik `root`: pembuatan butuh `sudo` dan keputusan kepemilikan/permission (uid 1000 untuk tenant, uid portal) sebelum bind mount.

### Gotchas dari kondisi repo aktual (2026-12-19)

- **PHP host vs target (teratasi sebagian):** PHP CLI host `8.5.13`, target 8.3/8.4. Platform Composer sudah dikunci `8.3.0` dan skeleton lulus di PHP 8.3.38. Tetap jalankan `composer`/`artisan` di container 8.3, bukan host, agar lockfile tidak bergeser.
- **MariaDB dev (teratasi):** `compose.yaml` kini `mariadb:10.11`. Bila volume `db_data` pernah diinisialisasi `mariadb:11`, data tidak bisa dibuka 10.11; reset dengan `podman-compose down -v` (menghapus data dev).
- **Dua file compose berbeda tujuan:** `compose.yaml` (root, dev portal, `artisan serve`) vs `infra/compose.yaml` (produksi, belum ada). Jangan menyalin `artisan serve`, bind mount `.:/var/www/html`, atau password `root` ke produksi.
- **Port dev:** `8083` (app), `5173` (vite), `3308` (db) terbuka ke semua interface secara default di compose dev; aman hanya di laptop dev.
- **`.env` lokal** sudah ter-ignore dan tidak masuk commit; pertahankan. Hanya `.env.example` yang boleh ter-track.
- **`AGENTS.md`/`CLAUDE.md`** meminta setup Laravel Boost sebelum bekerja. Jangan memasangnya otomatis tanpa persetujuan pemilik; ini menambah dependensi dan file konfigurasi.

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
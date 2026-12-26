<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.theme-init')
    <title>GilangLab Hosting — Deploy Laravel Tanpa Ribet Urus Server</title>
    <meta name="description" content="Mini-PaaS khusus Laravel: hubungkan repo Git, auto-deploy ke container terisolasi + database MariaDB, subdomain HTTPS gratis, dashboard .env, log, dan domain.">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-light-surface dark:bg-dark-surface font-sans text-light-on-surface dark:text-dark-on-surface antialiased">

{{-- ============ NAV ============ --}}
<header class="sticky top-0 z-50 border-b border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-lowest/90 dark:bg-dark-surface-container/90 backdrop-blur ">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">
        <a href="{{ url('/') }}" class="flex items-center gap-2 font-bold text-lg">
            <x-brand-logo class="h-11 w-auto" />
        </a>
        <nav class="hidden items-center gap-8 text-sm font-medium md:flex">
            <a href="#fitur" class="hover:text-light-primary dark:hover:text-dark-primary">Fitur</a>
            <a href="#pricing" class="hover:text-light-primary dark:hover:text-dark-primary">Harga</a>
            <a href="#cek-domain" class="hover:text-light-primary dark:hover:text-dark-primary">Cek Subdomain</a>
            <a href="#faq" class="hover:text-light-primary dark:hover:text-dark-primary">FAQ</a>
        </nav>
        <div class="flex items-center gap-2">
            @include('components.theme-toggle')
            @auth
                <a href="{{ route('dashboard') }}" class="btn btn-primary btn-sm bg-light-primary border-light-primary text-light-on-primary hover:bg-light-primary-container">Dashboard</a>
            @else
                <a href="{{ route('login') }}" class="btn btn-ghost btn-sm">Log in</a>
                <a href="{{ route('register') }}" class="btn btn-primary btn-sm bg-light-primary border-light-primary text-light-on-primary hover:bg-light-primary-container">Mulai Deploy</a>
            @endauth
        </div>
    </div>
</header>

{{-- ============ 1. HERO ============ --}}
<section class="mx-auto max-w-7xl px-4 pt-16 pb-14 sm:px-6 lg:px-8">
    <div class="grid items-center gap-12 lg:grid-cols-2">
        <div>
            <span class="badge badge-outline border-light-primary text-light-primary dark:text-dark-primary">Khusus Laravel · PHP 8.3 &amp; 8.4</span>
            <h1 class="mt-5 text-4xl font-extrabold tracking-tight sm:text-5xl">
                Deploy Laravel kamu dalam hitungan menit, <span class="text-light-primary dark:text-dark-primary">tanpa ribet urus server.</span>
            </h1>
            <p class="mt-5 text-lg text-light-on-surface-variant dark:text-dark-on-surface-variant ">
                Hubungkan repo Git — kami build &amp; deploy otomatis ke container terisolasi lengkap dengan
                database MariaDB, subdomain HTTPS gratis, dan dashboard untuk mengelola
                <code class="rounded bg-light-surface-container-low dark:bg-dark-surface-container-high px-1 ">.env</code>, log, dan domain.
            </p>
            <ul class="mt-6 space-y-2 text-sm font-medium">
                <li class="flex gap-2"><span class="material-symbols-outlined text-[20px] text-light-primary dark:text-dark-primary" aria-hidden="true">check_circle</span> Git push = auto-deploy lewat webhook</li>
                <li class="flex gap-2"><span class="material-symbols-outlined text-[20px] text-light-primary dark:text-dark-primary" aria-hidden="true">check_circle</span> Subdomain HTTPS gratis <code class="rounded bg-light-surface-container-low dark:bg-dark-surface-container-high px-1 ">namamu.gilanglab.web.id</code></li>
                <li class="flex gap-2"><span class="material-symbols-outlined text-[20px] text-light-primary dark:text-dark-primary" aria-hidden="true">check_circle</span> Database MariaDB terisolasi per project</li>
                <li class="flex gap-2"><span class="material-symbols-outlined text-[20px] text-light-primary dark:text-dark-primary" aria-hidden="true">check_circle</span> Rollback 1-klik &amp; backup database otomatis</li>
            </ul>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('register') }}" class="btn btn-lg bg-light-primary border-light-primary text-light-on-primary hover:bg-light-primary-container">Mulai Deploy Gratis Konsultasi →</a>
                <a href="#pricing" class="btn btn-lg btn-outline">Lihat Harga</a>
            </div>
            <p class="mt-4 text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">Aktivasi manual admin di awal (tanpa kartu kredit untuk mulai) · Pembayaran aman via Midtrans (QRIS, VA bank, e-wallet, kartu)</p>
        </div>

        {{-- Status preview widget (mock data, tanpa klaim menyesatkan) --}}
        <div class="overflow-hidden rounded-3xl border border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container shadow-xl" x-data="{ ram: 42 }">
            <div class="brand-gradient h-1.5 w-full"></div>
            <div class="p-5">
            <div class="flex items-center justify-between">
                <p class="font-semibold">tokokamu <span class="text-light-on-surface-variant dark:text-dark-on-surface-variant font-normal">· container preview</span></p>
                <span class="badge badge-success gap-1"><span class="h-2 w-2 rounded-full bg-light-surface-container-lowest dark:bg-dark-surface-container animate-pulse"></span> running</span>
            </div>
            <div class="mt-4 space-y-3 text-sm">
                <div>
                    <div class="flex justify-between text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant"><span>RAM</span><span x-text="ram + ' / 256 MB'"></span></div>
                    <div class="mt-1 h-2.5 rounded-full bg-light-surface-container-high dark:bg-dark-surface-container-high "><div class="h-2.5 rounded-full bg-light-primary transition-all duration-700" :style="'width:' + (ram/256*100) + '%'"></div></div>
                </div>
                <div class="flex justify-between text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant"><span>CPU</span><span>0.4%</span></div>
                <div class="flex justify-between text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant"><span>PHP-FPM</span><span>ondemand · OPcache aktif</span></div>
                <div class="flex justify-between text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant"><span>Database</span><span>MariaDB 10.11 · terisolasi</span></div>
            </div>
            <div class="mt-4 rounded-xl bg-terminal-bg p-3 font-mono text-xs text-terminal-accent">
                <p>$ git push origin main</p>
                <p class="text-light-on-surface-variant dark:text-dark-on-surface-variant">→ clone &amp; composer install … <span class="text-terminal-accent">done</span></p>
                <p class="text-light-on-surface-variant dark:text-dark-on-surface-variant">→ migrate &amp; cache … <span class="text-terminal-accent">done</span></p>
                <p>→ live di <span class="underline">tokokamu.gilanglab.web.id</span></p>
            </div>
            <div class="mt-3 flex gap-2">
                <button class="btn btn-xs btn-outline" @click="ram = Math.max(24, ram - 18)">− RAM</button>
                <button class="btn btn-xs btn-outline" @click="ram = Math.min(250, ram + 18)">+ RAM</button>
                <span class="ml-auto text-[11px] text-light-on-surface-variant dark:text-dark-on-surface-variant self-center">widget pratinjau interaktif</span>
            </div>
            </div>
        </div>
    </div>
</section>

{{-- ============ 3a. INFRA CARDS ============ --}}
<section id="fitur" class="border-y border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-low dark:bg-dark-surface-container-lowest py-14 ">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <h2 class="text-2xl font-bold sm:text-3xl">Infrastruktur serius, DX yang ringan</h2>
        <p class="mt-2 text-light-on-surface-variant dark:text-dark-on-surface-variant ">Semua yang biasanya kamu urus manual di VPS, sudah otomatis di sini.</p>
        <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ([
                ['database', 'Storage pool besar', 'Kuota disk jelas per plan (2/5/10 GB untuk kode + storage) di atas pool penyimpanan server yang lega.'],
                ['monitoring', 'Monitoring live', 'Pantau RAM & CPU container real-time dari dashboard — tanpa daemon berat.'],
                ['backup', 'Backup otomatis ke R2', 'Dump database harian/mingguan ke Cloudflare R2 dengan retensi 14 hari, sudah teruji restore.'],
                ['lock', 'SSL & proteksi', 'HTTPS gratis untuk subdomain (wildcard level-1) dan custom domain terverifikasi, di balik Cloudflare WAF.'],
                ['shield', 'Isolasi ketat', 'Container, network, dan database per project terpisah — tidak bisa saling mengintip, tidak menyentuh layanan host.'],
                ['bolt', 'Laravel-native', 'Composer install, artisan migrate + config/route/view cache, dan build Vite otomatis bila manifest belum ada.'],
            ] as [$icon, $title, $desc])
                <div class="rounded-2xl border border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container p-5 ">
                    <span class="material-symbols-outlined text-3xl text-light-primary dark:text-dark-primary" aria-hidden="true">{{ $icon }}</span>
                    <h3 class="mt-3 font-semibold">{{ $title }}</h3>
                    <p class="mt-1 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant ">{{ $desc }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ============ 2. PRICING ============ --}}
<section id="pricing" class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8" x-data="{ yearly: false }">
    <div class="text-center">
        <h2 class="text-3xl font-bold">Harga transparan, resource jelas</h2>
        <p class="mt-2 text-light-on-surface-variant dark:text-dark-on-surface-variant ">Semua plan termasuk subdomain HTTPS gratis, database terisolasi, dan deploy otomatis.</p>
        <div class="mt-6 inline-flex items-center gap-3">
            <span :class="!yearly ? 'font-bold' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant'">Bulanan</span>
            <input type="checkbox" class="toggle toggle-success" x-model="yearly" aria-label="Toggle tahunan" />
            <span :class="yearly ? 'font-bold' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant'">Tahunan <span class="badge badge-success badge-sm">hemat ±17%</span></span>
        </div>
    </div>

    <div class="mt-10 grid gap-6 md:grid-cols-3">
        @php
            $fallbackPlans = [
                (object) ['slug' => 'starter', 'name' => 'Starter', 'price_monthly_idr' => 15000, 'ram_limit_mb' => 256, 'cpu_limit' => '0.50', 'disk_quota_mb' => 2048, 'max_projects' => 1, 'allow_custom_domain' => false, 'max_custom_domains' => 0, 'allow_webhook' => true],
                (object) ['slug' => 'standard', 'name' => 'Standard', 'price_monthly_idr' => 35000, 'ram_limit_mb' => 384, 'cpu_limit' => '0.75', 'disk_quota_mb' => 5120, 'max_projects' => 1, 'allow_custom_domain' => true, 'max_custom_domains' => 1, 'allow_webhook' => true],
                (object) ['slug' => 'pro', 'name' => 'Pro', 'price_monthly_idr' => 75000, 'ram_limit_mb' => 512, 'cpu_limit' => '1.00', 'disk_quota_mb' => 10240, 'max_projects' => 1, 'allow_custom_domain' => true, 'max_custom_domains' => 2, 'allow_webhook' => true],
            ];
            $displayPlans = ($plans ?? collect())->isNotEmpty() ? $plans : collect($fallbackPlans);
        @endphp
        @foreach ($displayPlans as $plan)
            @php $recommended = $plan->slug === 'standard'; @endphp
            <div class="relative rounded-3xl border {{ $recommended ? 'border-light-primary ring-2 ring-light-primary/30' : 'border-light-outline-variant dark:border-dark-outline-variant ' }} bg-light-surface-container-lowest dark:bg-dark-surface-container p-6 ">
                @if ($recommended)
                    <span class="badge badge-success absolute -top-3 left-6">Direkomendasikan</span>
                @endif
                <h3 class="text-lg font-bold">{{ $plan->name }}</h3>
                <p class="mt-3">
                    <span class="text-3xl font-extrabold" x-text="yearly ? 'Rp' + Math.round({{ (int) $plan->price_monthly_idr }} * 10 / 12).toLocaleString('id-ID') : 'Rp{{ number_format((int) $plan->price_monthly_idr, 0, ',', '.') }}'"></span>
                    <span class="text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">/bulan</span>
                </p>
                <p class="text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant" x-show="yearly">ditagih tahunan</p>
                <ul class="mt-5 space-y-2 text-sm">
                    <li class="flex justify-between"><span>RAM container</span><strong>{{ $plan->ram_limit_mb }} MB</strong></li>
                    <li><div class="h-1.5 rounded-full bg-light-surface-container-high dark:bg-dark-surface-container-high "><div class="h-1.5 rounded-full bg-light-primary" style="width: {{ min(100, $plan->ram_limit_mb / 512 * 100) }}%"></div></div></li>
                    <li class="flex justify-between"><span>CPU</span><strong>{{ $plan->cpu_limit }} vCPU</strong></li>
                    <li class="flex justify-between"><span>Disk</span><strong>{{ rtrim(rtrim(number_format($plan->disk_quota_mb / 1024, 1, '.', ''), '0'), '.') }} GB</strong></li>
                    <li class="flex justify-between"><span>Project Laravel</span><strong>{{ $plan->max_projects }}</strong></li>
                    <li class="flex justify-between"><span>Subdomain gratis</span><strong>✓ HTTPS</strong></li>
                    <li class="flex justify-between"><span>Custom domain</span><strong>{{ $plan->allow_custom_domain ? 'maks. '.$plan->max_custom_domains : '—' }}</strong></li>
                    <li class="flex justify-between"><span>Git webhook</span><strong>{{ $plan->allow_webhook ? '✓' : '—' }}</strong></li>
                    <li class="flex justify-between"><span>Backup DB</span><strong>{{ $plan->slug === 'starter' ? 'Mingguan' : 'Harian' }}</strong></li>
                    <li class="flex justify-between"><span>PHP</span><strong>8.3 / 8.4</strong></li>
                </ul>
                <a href="{{ route('register') }}" class="btn mt-6 w-full {{ $recommended ? 'bg-light-primary border-light-primary text-light-on-primary hover:bg-light-primary-container' : 'btn-outline' }}">Pilih {{ $plan->name }}</a>
            </div>
        @endforeach
    </div>

    {{-- Feature group accordions --}}
    <div class="mx-auto mt-10 max-w-3xl space-y-2" x-data="{ open: null }">
        @foreach ([
            ['Deploy & Git', 'Repo public maupun private (SSH deploy key read-only), auto-deploy tiap push lewat webhook GitHub, build composer + Vite otomatis, rollback 1-klik ke deployment sebelumnya.'],
            ['Database & Backup', 'Satu database MariaDB 10.11 terisolasi per project lengkap dengan kredensialnya, export dump kapan saja, dan backup terjadwal ke Cloudflare R2 (demo restore teruji).'],
            ['Domain & SSL', 'Subdomain {nama}.gilanglab.web.id dengan HTTPS gratis, plus custom domain milikmu sendiri setelah verifikasi TXT — route hanya aktif setelah domain terbukti milikmu.'],
            ['Keamanan & Isolasi', 'Setiap project di container & network terisolasi dengan limit RAM/CPU ketat, .env terenkripsi, dan firewall yang memblokir akses ke jaringan/host server.'],
        ] as $i => [$title, $desc])
            <div class="rounded-2xl border border-light-outline-variant dark:border-dark-outline-variant ">
                <button class="flex w-full items-center justify-between p-4 font-semibold" @click="open = open === {{ $i }} ? null : {{ $i }}">
                    {{ $title }} <span x-text="open === {{ $i }} ? '−' : '+'"></span>
                </button>
                <p class="px-4 pb-4 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant " x-show="open === {{ $i }}" x-cloak>{{ $desc }}</p>
            </div>
        @endforeach
    </div>
</section>

{{-- ============ Subdomain checker ============ --}}
<section id="cek-domain" class="border-y border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-low dark:bg-dark-surface-container-lowest py-14 ">
    <div class="mx-auto max-w-3xl px-4 text-center sm:px-6" x-data="{ slug: '', checked: false, reserved: ['panel','admin','api','www','mail','ai','katiber','db','ssh','ftp','status','ns1','ns2','gilanglab'], get valid(){ return /^[a-z0-9]([a-z0-9-]{1,28}[a-z0-9])?$/.test(this.slug) }, get taken(){ return ['toko','demo','test','app'].includes(this.slug) } }">
        <h2 class="text-2xl font-bold">Cek subdomain impianmu</h2>
        <p class="mt-2 text-light-on-surface-variant dark:text-dark-on-surface-variant ">Setiap project mendapat alamat HTTPS gratis. Ketik nama yang kamu mau:</p>
        <div class="mx-auto mt-6 flex max-w-xl items-center gap-2">
            <input type="text" placeholder="namatoko" x-model="slug" @input="checked = false" class="input input-bordered w-full font-mono" />
            <span class="whitespace-nowrap text-light-on-surface-variant dark:text-dark-on-surface-variant">.gilanglab.web.id</span>
            <button class="btn bg-light-primary border-light-primary text-light-on-primary hover:bg-light-primary-container" @click="checked = true">Cek</button>
        </div>
        <div class="mt-4 text-sm font-medium" x-show="checked">
            <span x-show="!valid" class="text-light-error dark:text-dark-error">Format belum valid (huruf kecil/angka/strip, 1–30 karakter, tanpa strip di ujung).</span>
            <span x-show="valid && reserved.includes(slug)" class="text-warning dark:text-brand-amber">Nama ini termasuk yang direservasi sistem.</span>
            <span x-show="valid && !reserved.includes(slug) && taken" class="text-warning dark:text-brand-amber">Kemungkinan sudah dipakai — coba tambahan kata/angka.</span>
            <span x-show="valid && !reserved.includes(slug) && !taken" class="text-success dark:text-brand-tosca">✓ <span class="font-mono" x-text="slug"></span>.gilanglab.web.id terlihat tersedia — amankan dengan daftar sekarang.</span>
        </div>
        <p class="mt-2 text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">Pengecekan pratinjau di halaman ini; ketersediaan final dipastikan saat registrasi project.</p>
    </div>
</section>

{{-- ============ 4. Guided matcher ============ --}}
<section class="mx-auto max-w-3xl px-4 py-14 sm:px-6" x-data="{ tipe: null, domain: null, backup: null, get rekomendasi(){ if(this.tipe==='usaha' || this.domain===true) return 'Pro'; if(this.tipe==='produksi' || this.backup===true) return 'Standard'; return 'Starter'; } }">
    <h2 class="text-center text-2xl font-bold">Bingung pilih plan?</h2>
    <p class="mt-2 text-center text-light-on-surface-variant dark:text-dark-on-surface-variant ">Jawab 3 pertanyaan singkat:</p>
    <div class="mt-8 space-y-3">
        @foreach ([
            ['tipe', 'Project ini untuk…', [['tugas', 'Tugas kuliah / portofolio'], ['usaha', 'Toko/UMKM (ada transaksi)'], ['produksi', 'Aplikasi produksi kecil']]],
            ['domain', 'Butuh custom domain sendiri?', [[true, 'Ya'], [false, 'Cukup subdomain gratis']]],
            ['backup', 'Backup database harian penting?', [[true, 'Penting'], [false, 'Mingguan cukup']]],
        ] as [$key, $question, $options])
            <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-light-outline-variant dark:border-dark-outline-variant p-4 ">
                <p class="w-full font-medium sm:w-auto sm:flex-1">{{ $question }}</p>
                @foreach ($options as [$value, $label])
                    <button class="btn btn-sm" :class="{{ $key }} === {{ json_encode($value) }} ? 'bg-light-primary border-light-primary text-light-on-primary dark:text-dark-on-primary' : 'btn-outline'" @click="{{ $key }} = {{ json_encode($value) }}">{{ $label }}</button>
                @endforeach
            </div>
        @endforeach
    </div>
    <div class="mt-5 rounded-2xl bg-light-secondary-container dark:bg-dark-secondary-container p-5 text-center " x-show="tipe !== null">
        <p class="text-sm">Rekomendasi untuk kamu:</p>
        <p class="text-xl font-extrabold text-light-primary dark:text-dark-primary " x-text="rekomendasi + ' — sesuai kebutuhan project-mu'"></p>
        <a href="#pricing" class="btn btn-primary btn-sm mt-3 bg-light-primary border-light-primary text-light-on-primary hover:bg-light-primary-container">Lihat Plan <span x-text="rekomendasi"></span></a>
    </div>
</section>

{{-- ============ FAQ ============ --}}
<section id="faq" class="border-t border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-low dark:bg-dark-surface-container-lowest py-14 ">
    <div class="mx-auto max-w-3xl px-4 sm:px-6" x-data="{ q: '' }">
        <h2 class="text-center text-2xl font-bold">Pertanyaan yang sering diajukan</h2>
        <input type="search" placeholder="Cari pertanyaan… (mis. domain, backup, pembayaran)" x-model="q" class="input input-bordered mt-6 w-full" />
        <div class="mt-6 space-y-2">
            @foreach ([
                ['Apakah hanya untuk Laravel?', 'Ya. GilangLab Hosting memang khusus aplikasi Laravel (PHP 8.3/8.4) di MVP ini — fokus supaya deploy, database, dan .env-nya serba otomatis untuk framework tersebut.'],
                ['Bagaimana cara auto-deploy bekerja?', 'Hubungkan repo Git (public, atau private dengan SSH deploy key read-only), daftarkan webhook GitHub dari panel. Setiap push ke branch pilihanmu akan memicu build (composer + Vite bila perlu), migrasi, lalu container diperbarui tanpa downtime berarti.'],
                ['Bisa pakai domain saya sendiri?', 'Bisa di plan Standard & Pro. Tambahkan domain di panel, pasang record TXT verifikasi dan CNAME dari DNS domainmu, klik Verifikasi — route HTTPS hanya dibuka setelah domain terbukti milikmu.'],
                ['Apakah database saya terisolasi?', 'Ya. Setiap project mendapat satu database MariaDB dan satu user khusus dengan grant terbatas hanya ke database itu, di dalam container & network terpisah.'],
                ['Bagaimana backup & restore bekerja?', 'Database di-dump terjadwal (harian/mingguan sesuai plan) ke Cloudflare R2 dengan retensi 14 hari, plus tombol Backup dan Export DB manual kapan saja dari dashboard.'],
                ['PHP versi apa saja?', 'PHP 8.3 dan 8.4 (dipilih per project, image tenant terpisah), keduanya dengan PHP-FPM ondemand dan OPcache.'],
                ['Apa yang terjadi saat langganan habis?', 'Project otomatis di-suspend: container dimatikan dan pengunjung melihat halaman Suspended. Data (kode & database) tetap aman — perpanjang masa aktif untuk menghidupkannya kembali.'],
                ['Pembayaran lewat apa saja?', 'Melalui Midtrans: transfer VA bank, e-wallet, QRIS, dan kartu. Aktivasi otomatis begitu pembayaran terkonfirmasi lewat webhook Midtrans.'],
            ] as $i => [$question, $answer])
                <div class="rounded-2xl border border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container " x-data="{ open: false }" x-show="'{{ strtolower(addslashes($question.' '.$answer)) }}'.includes(q.toLowerCase()) || q === ''">
                    <button class="flex w-full items-center justify-between p-4 text-left font-semibold" @click="open = !open">
                        <span>{{ $question }}</span><span x-text="open ? '−' : '+'"></span>
                    </button>
                    <p class="px-4 pb-4 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant " x-show="open" x-cloak>{{ $answer }}</p>
                </div>
            @endforeach
            <p class="text-center text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant" x-show="q !== ''">Tidak menemukan jawaban? Coba kata kunci lain, atau hubungi kami lewat footer.</p>
        </div>
    </div>
</section>

{{-- ============ CTA penutup ============ --}}
<section class="mx-auto max-w-7xl px-4 py-16 text-center sm:px-6 lg:px-8">
    <h2 class="text-3xl font-extrabold">Siap deploy Laravel pertamamu?</h2>
    <p class="mx-auto mt-3 max-w-xl text-light-on-surface-variant dark:text-dark-on-surface-variant ">Daftar, pilih plan, hubungkan repo — sisanya biar pipeline kami yang bekerja.</p>
    @auth
        <a href="{{ route('dashboard') }}" class="btn btn-lg mt-6 bg-light-primary border-light-primary text-light-on-primary hover:bg-light-primary-container">Buka Dashboard</a>
    @else
        <a href="{{ route('register') }}" class="btn btn-lg mt-6 bg-light-primary border-light-primary text-light-on-primary hover:bg-light-primary-container">Buat Akun Gratis</a>
    @endauth
</section>

{{-- ============ FOOTER ============ --}}
<footer class="border-t border-light-outline-variant dark:border-dark-outline-variant ">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:px-6 md:grid-cols-4 lg:px-8">
        <div>
            <p class="font-bold">GilangLab<span class="text-light-primary dark:text-dark-primary">Hosting</span></p>
            <p class="mt-2 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">Mini-PaaS khusus Laravel — ringan, terisolasi, dan terjangkau untuk project kuliah, portofolio, dan UMKM kecil.</p>
        </div>
        <div>
            <p class="font-semibold text-sm">Produk</p>
            <ul class="mt-3 space-y-2 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">
                <li><a href="#pricing" class="hover:text-light-primary dark:hover:text-dark-primary">Harga</a></li>
                <li><a href="#fitur" class="hover:text-light-primary dark:hover:text-dark-primary">Fitur</a></li>
                <li><a href="#cek-domain" class="hover:text-light-primary dark:hover:text-dark-primary">Cek Subdomain</a></li>
            </ul>
        </div>
        <div>
            <p class="font-semibold text-sm">Akun</p>
            <ul class="mt-3 space-y-2 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">
                <li><a href="{{ route('register') }}" class="hover:text-light-primary dark:hover:text-dark-primary">Daftar</a></li>
                <li><a href="{{ route('login') }}" class="hover:text-light-primary dark:hover:text-dark-primary">Log in</a></li>
                <li><a href="{{ route('dashboard') }}" class="hover:text-light-primary dark:hover:text-dark-primary">Dashboard</a></li>
            </ul>
        </div>
        <div>
            <p class="font-semibold text-sm">Bantuan</p>
            <ul class="mt-3 space-y-2 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">
                <li><a href="#faq" class="hover:text-light-primary dark:hover:text-dark-primary">FAQ</a></li>
                <li><span>Hubungi kami lewat halaman kontak yang akan ditambahkan.</span></li>
            </ul>
        </div>
    </div>
    <div class="border-t border-light-outline-variant dark:border-dark-outline-variant py-4 text-center text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant ">
        © {{ date('Y') }} GilangLab Hosting · Dibuat khusus untuk aplikasi Laravel
    </div>
</footer>

</body>
</html>

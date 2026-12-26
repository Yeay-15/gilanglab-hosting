<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.theme-init')
    <title>Dokumentasi — GilangLab Hosting</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-light-surface-container-low dark:bg-dark-surface-container-lowest font-sans text-light-on-surface dark:text-dark-on-surface antialiased">
<header class="sticky top-0 z-30 border-b border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">
        <a href="{{ url('/') }}" class="shrink-0">
            <img src="{{ asset('images/logo-horizontal.png') }}" alt="GilangLab Hosting" class="h-11 w-auto">
        </a>
        <nav class="flex items-center gap-2">
            @include('components.theme-toggle')
            <a href="{{ url('/') }}" class="btn btn-ghost btn-sm">Beranda</a>
            <a href="{{ route('plans.index') }}" class="btn btn-ghost btn-sm">Harga</a>
            @auth
                <a href="{{ route('dashboard') }}" class="btn btn-sm border-light-primary bg-light-primary text-light-on-primary hover:bg-light-primary-container">Dashboard</a>
            @else
                <a href="{{ route('login') }}" class="btn btn-sm border-light-primary bg-light-primary text-light-on-primary hover:bg-light-primary-container">Masuk</a>
            @endauth
        </nav>
    </div>
</header>

<main class="mx-auto max-w-4xl px-4 py-12 sm:px-6">
    <h1 class="text-3xl font-extrabold">Dokumentasi &amp; Knowledge Base</h1>
    <p class="mt-2 text-light-on-surface-variant dark:text-dark-on-surface-variant">Panduan singkat menjalankan aplikasi Laravel-mu di GilangLab Hosting.</p>

    <div class="mt-10 space-y-8">
        @foreach ([
            ['rocket_launch', '1. Mulai: buat project dari repo Git', [
                'Aktifkan langganan dulu (Plans → Minta Aktivasi → bayar via Midtrans, atau minta admin mengaktifkan).',
                'Projects → Project Baru: isi nama, slug (menjadi nama.gilanglab.web.id), versi PHP 8.3/8.4, URL repo, dan branch.',
                'Repo harus aplikasi Laravel utuh (ada artisan + composer.json). Sistem otomatis membuat database MariaDB khusus project-mu beserta kredensialnya.',
            ]],
            ['key', '2. Repo private: deploy key SSH', [
                'Centang "Repository private" (atau pakai URL git@github.com:...). Public key akan tampil di halaman project.',
                'Di GitHub: Settings → Deploy keys → Add deploy key, tempel public key tersebut (read-only). Tanpa langkah ini clone repo private akan gagal.',
            ]],
            ['webhook', '3. Auto-deploy: webhook GitHub', [
                'Di halaman project, salin Payload URL + Secret webhook, lalu di GitHub: Settings → Webhooks → Add webhook (content type application/json, just the push event).',
                'Setiap push ke branch yang dipilih akan memicu deploy otomatis — pantau di seksi Riwayat Deploy.',
            ]],
            ['tune', '4. Environment (.env)', [
                'Editor .env di halaman project tersimpan terenkripsi. Kunci DB_* dan APP_URL terkunci dan selalu diisi dari data project-mu — jangan dihapus.',
                'Perubahan .env berlaku setelah container di-restart atau deploy berikutnya.',
            ]],
            ['language', '5. Domain & SSL', [
                'Subdomain {slug}.gilanglab.web.id langsung HTTPS gratis. Custom domain (plan Standard/Pro): tambah domain, pasang TXT _gilanglab-verify.{domain} = token dari panel, lalu CNAME domainmu ke cname.gilanglab.web.id, kemudian klik Verifikasi DNS.',
                'Route custom domain hanya dibuka setelah TXT terbaca benar — domain yang belum terbukti tidak akan pernah diarahkan ke aplikasimu.',
            ]],
            ['history', '6. Rollback, backup & file manager', [
                'Rollback 1-klik tersedia di Riwayat Deploy untuk deployment yang berhasil. Log aplikasi (laravel.log) bisa di-tail 200 baris dari dashboard.',
                'Backup database terjadwal tersimpan di Cloudflare R2 (demo restore teruji); Export DB manual kapan saja dari tombol Export DB.',
                'File Manager membuka shared/storage/app project-mu secara on-demand dan mati otomatis setelah 15 menit idle.',
            ]],
            ['help', '7. Troubleshooting cepat', [
                'Deploy gagal di clone: pastikan deploy key terdaftar benar atau URL repo bisa diakses publik.',
                'Halaman error 500 setelah deploy: cek Log Aplikasi dan log deploy di Riwayat Deploy — keduanya menyebut langkah yang gagal.',
                'Langganan lewat masa aktif: project di-suspend (halaman Suspended). Perpanjang dari halaman Subscriptions untuk menghidupkan kembali.',
            ]],
        ] as [$icon, $title, $points])
            <section class="rounded-2xl border border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container p-6 shadow-sm">
                <h2 class="flex items-center gap-2 text-lg font-bold">
                    <span class="material-symbols-outlined text-light-primary dark:text-dark-primary" aria-hidden="true">{{ $icon }}</span> {{ $title }}
                </h2>
                <ul class="mt-3 list-disc space-y-1.5 pl-5 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">
                    @foreach ($points as $point)
                        <li>{{ $point }}</li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</main>

<footer class="border-t border-light-outline-variant dark:border-dark-outline-variant py-6 text-center text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">
    © {{ date('Y') }} GilangLab Hosting · Dokumentasi
</footer>
</body>
</html>

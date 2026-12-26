<?php

return [
    /*
    |--------------------------------------------------------------------------
    | GilangLab Hosting (Portal) configuration
    |--------------------------------------------------------------------------
    | Budget RAM bersih tenant di server produksi ~2,200 MiB (HANDOFF bag. 3,
    | PRD bag. 3). Subscription baru hanya boleh diaktifkan admin selama
    | total ram_limit_mb subscription aktif tidak melewati budget ini.
    */
    'ram_budget_mb' => (int) env('PAAS_RAM_BUDGET_MB', 2200),

    // Base URL Docker API untuk DockerProxyClient (Stage 1E, PRD bag. 9).
    'docker_api_url' => env('PAAS_DOCKER_API_URL', 'http://docker_socket_proxy:2375'),

    // Base URL Caddy Admin API untuk CaddyRouteManager (Stage 1F, PRD bag. 9).
    'caddy_admin_url' => env('PAAS_CADDY_ADMIN_URL', 'http://caddy:2019'),

    // Root bind-mount tenant di host (volume: {tenant_root}/tenants/{id}/...).
    'tenant_root' => env('PAAS_TENANT_ROOT', '/srv/paas'),

    // Nama container Caddy yang dipasang portal ke setiap network tenant
    // agar bisa menjangkau tenant_{id}_app:8080 (Stage 1F).
    'caddy_container_name' => env('PAAS_CADDY_CONTAINER', 'paas_caddy'),

    // Cloudflare R2 (S3-compatible) untuk backup harian (Fase 3A).
    // Kosong = fallback lokal ke {tenant_root}/backups saja.
    'r2' => [
        'account_id' => env('R2_ACCOUNT_ID', ''),
        'access_key_id' => env('R2_ACCESS_KEY_ID', ''),
        'secret_access_key' => env('R2_SECRET_ACCESS_KEY', ''),
        'bucket' => env('R2_BUCKET', 'gilanglab-backups'),
    ],

    'backup_retention_days' => (int) env('PAAS_BACKUP_RETENTION_DAYS', 14),

    // Midtrans Snap (Fase 3C). Kosong = checkout manual lama (admin approve).
    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY', ''),
        'client_key' => env('MIDTRANS_CLIENT_KEY', ''),
        'merchant_id' => env('MIDTRANS_MERCHANT_ID', ''),
        'is_production' => filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN),
    ],

    // Notifikasi Telegram (opsional; kosong = hanya log).
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN', ''),
        'chat_id' => env('TELEGRAM_CHAT_ID', ''),
    ],

    // Base URL HTTP Caddy untuk health check deploy (Stage 1G): portal tidak
    // berada di network tenant, jadi probe dilakukan lewat Caddy + Host header.
    'caddy_http_url' => env('PAAS_CADDY_HTTP_URL', 'http://caddy:8088'),
];

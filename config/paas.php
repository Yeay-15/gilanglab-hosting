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

    // Base URL HTTP Caddy untuk health check deploy (Stage 1G): portal tidak
    // berada di network tenant, jadi probe dilakukan lewat Caddy + Host header.
    'caddy_http_url' => env('PAAS_CADDY_HTTP_URL', 'http://caddy:8088'),
];

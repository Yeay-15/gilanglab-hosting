<?php

namespace App\Services\Docker;

use App\Models\Plan;
use App\Models\Project;
use App\Services\Docker\Exceptions\DockerProxyException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Wrapper HTTP ke tecnativa/docker-socket-proxy (ADR-04, PRD bag. 9).
 *
 * Keamanan: proxy hanya menyaring PATH, bukan isi body — POST /containers
 * dengann payload berbahaya (Privileged, bind arbitrer) akan diteruskan
 * ke engine. Karena itu SETIAP payload create-container divalidasi di
 * sini sebelum dikirim (assertSafePayload + builder template tertutup).
 */
class DockerProxyClient
{
    /** @var list<string> */
    private const ALLOWED_IMAGES = [
        'gilanglab/laravel-tenant:8.3',
        'gilanglab/laravel-tenant:8.4',
    ];

    private const TMPFS_RUN = 'rw,exec,nosuid,nodev,mode=1777';

    /** @var list<string> Image yang boleh dipakai builder container ephemeral (Stage 1G). */
    private const BUILDER_IMAGES = [
        'composer:2',
        'gilanglab/laravel-tenant:8.3',
        'gilanglab/laravel-tenant:8.4',
        'node:22-alpine',
        'filebrowser/filebrowser:latest',
    ];

    public function __construct(
        private readonly string $baseUrl,
    ) {}

    public static function fromConfig(): static
    {
        return new static((string) config('paas.docker_api_url', 'http://docker_socket_proxy:2375'));
    }

    // ------------------------------------------------------------------
    // Tenant container spec
    // ------------------------------------------------------------------

    /**
     * Bangun payload create-container tenant dari project + plan-nya.
     * Subscription & plan harus sudah dimuat (relasi) oleh pemanggil.
     *
     * @return array{Image:string,Env:list<string>,HostConfig:array<string,mixed>,NetworkingConfig:array<string,mixed>}
     */
    public function buildTenantSpec(Project $project): array
    {
        $plan = $project->subscription?->plan;

        if ($plan === null) {
            throw new InvalidArgumentException('Project tidak punya subscription/plan untuk membangun spec container.');
        }

        $memoryBytes = $plan->ram_limit_mb * 1024 * 1024;
        $env = $this->tenantEnv($project, $plan);

        $spec = [
            'Image' => 'gilanglab/laravel-tenant:'.$project->php_version,
            'Env' => $env,
            'HostConfig' => [
                'Memory' => $memoryBytes,
                // ADR-08: memory-swap = memory (tenant tidak boleh menghisap swap HDD).
                'MemorySwap' => $memoryBytes,
                'NanoCpus' => (int) round($plan->cpu_limit * 1_000_000_000),
                'PidsLimit' => 100,
                'SecurityOpt' => ['no-new-privileges:true'],
                // Kontrak runtime Fase 0c: s6-overlay butuh /run world-writable.
                'Tmpfs' => ['/run' => self::TMPFS_RUN],
                'Binds' => [
                    $this->tenantRoot().'/tenants/'.$project->id.'/current:/var/www/html:ro',
                    // Shared persistent assets sebagai mount (bukan symlink:
                    // symlink absolut host tidak resolve di dalam container).
                    $this->tenantRoot().'/tenants/'.$project->id.'/shared/.env:/var/www/html/.env:ro',
                    $this->tenantRoot().'/tenants/'.$project->id.'/shared/storage:/var/www/html/storage:rw',
                ],
                'RestartPolicy' => ['Name' => 'unless-stopped'],
            ],
            'NetworkingConfig' => [
                'EndpointsConfig' => [
                    $project->network_name => new \stdClass,
                    'paas_db_net' => new \stdClass,
                ],
            ],
        ];

        $this->assertSafePayload($spec, (int) $project->id);

        return $spec;
    }

    /**
     * Validasi payload create-container. Dipakai builder tenant DAN
     * siapa pun yang memanggil createContainer langsung.
     *
     * @param  array<string,mixed>  $payload
     */
    public function assertSafePayload(array $payload, ?int $tenantId = null): void
    {
        $image = $payload['Image'] ?? null;

        if (! is_string($image) || ! in_array($image, self::ALLOWED_IMAGES, true)) {
            throw new InvalidArgumentException('Image tidak diizinkan: '.var_export($image, true));
        }

        $host = $payload['HostConfig'] ?? [];

        if (! empty($host['Privileged'])) {
            throw new InvalidArgumentException('Privileged container dilarang.');
        }

        $memory = (int) ($host['Memory'] ?? 0);
        $swap = (int) ($host['MemorySwap'] ?? 0);

        if ($memory <= 0 || $memory !== $swap) {
            throw new InvalidArgumentException('Memory harus positif dan MemorySwap = Memory (ADR-08).');
        }

        if ((int) ($host['PidsLimit'] ?? 0) !== 100) {
            throw new InvalidArgumentException('PidsLimit wajib 100.');
        }

        $securityOpt = $host['SecurityOpt'] ?? [];
        if (! in_array('no-new-privileges:true', (array) $securityOpt, true)) {
            throw new InvalidArgumentException('SecurityOpt wajib memuat no-new-privileges:true.');
        }

        $tmpfs = $host['Tmpfs'] ?? [];
        if (($tmpfs['/run'] ?? null) !== self::TMPFS_RUN) {
            throw new InvalidArgumentException('Tmpfs /run wajib persis: '.self::TMPFS_RUN);
        }

        foreach ((array) ($host['Binds'] ?? []) as $bind) {
            $parts = explode(':', (string) $bind, 3);
            $source = $parts[0] ?? '';
            $target = $parts[1] ?? '';

            $allowedPrefix = $this->tenantRoot().'/tenants/'.($tenantId ?? '').'/';

            if ($tenantId === null || ! str_starts_with($source, $allowedPrefix)) {
                throw new InvalidArgumentException('Bind mount di luar allowlist tenant: '.$bind);
            }

            if (! in_array($target, ['/var/www/html', '/var/www/html/.env', '/var/www/html/storage'], true)) {
                throw new InvalidArgumentException('Target bind mount tidak diizinkan: '.$bind);
            }
        }
    }

    /**
     * Validasi payload builder container (composer/artisan/node ephemeral).
     * Jalur ini SENGAJA terpisah dari assertSafePayload() tenant agar
     * validator tenant tidak pernah longgar.
     *
     * @param  array<string,mixed>  $payload
     */
    public function assertSafeBuilderPayload(array $payload, int $tenantId): void
    {
        $image = $payload['Image'] ?? null;

        if (! is_string($image) || ! in_array($image, self::BUILDER_IMAGES, true)) {
            throw new InvalidArgumentException('Image builder tidak diizinkan: '.var_export($image, true));
        }

        $host = $payload['HostConfig'] ?? [];

        if (! empty($host['Privileged'])) {
            throw new InvalidArgumentException('Privileged container dilarang.');
        }

        if ((int) ($host['Memory'] ?? 0) <= 0) {
            throw new InvalidArgumentException('Builder container wajib punya batas Memory.');
        }

        $allowedPrefix = $this->tenantRoot().'/tenants/'.$tenantId.'/';

        foreach ((array) ($host['Binds'] ?? []) as $bind) {
            $parts = explode(':', (string) $bind, 3);
            $source = $parts[0] ?? '';
            $target = $parts[1] ?? '';

            if (! str_starts_with($source, $allowedPrefix)) {
                throw new InvalidArgumentException('Bind builder di luar allowlist tenant: '.$bind);
            }

            if (! in_array($target, ['/app', '/var/www/html', '/var/www/html/.env', '/var/www/html/storage', '/srv'], true)) {
                throw new InvalidArgumentException('Target bind builder tidak diizinkan: '.$bind);
            }
        }
    }

    /**
     * Buat + start container long-running non-tenant (filebrowser Fase 3B).
     * Validasi builder yang sama dipakai; pull image eksternal seperti ephemeral.
     *
     * @param  array<string,mixed>  $payload
     */
    public function startLongRunning(string $name, array $payload, int $tenantId): string
    {
        $this->assertSafeBuilderPayload($payload, $tenantId);

        $image = (string) ($payload['Image'] ?? '');
        if (! in_array($image, self::ALLOWED_IMAGES, true)) {
            $this->pullImage($image);
        }

        $response = $this->request('POST', '/containers/create', $payload, [201], ['name' => $name]);
        $id = (string) ($response['Id'] ?? throw new DockerProxyException('Response create container tanpa Id.'));

        $this->startContainer($id);

        return $id;
    }

    public function pullImage(string $image): void
    {
        [$name, $tag] = array_pad(explode(':', $image, 2), 2, 'latest');

        $this->request('POST', '/images/create', null, [200], [
            'fromImage' => $name,
            'tag' => $tag,
        ], 600);
    }

    /**
     * Jalankan builder container sampai selesai, kembalikan exit code + log,
     * lalu hapus container (force). Dipakai composer/artisan/node (Stage 1G).
     *
     * @param  array<string,mixed>  $payload
     * @return array{exit_code:int, logs:string, container_id:string}
     */
    public function runEphemeral(string $name, array $payload, int $tenantId): array
    {
        $this->assertSafeBuilderPayload($payload, $tenantId);

        // Engine tidak otomatis pull saat create API: tarik dulu image builder
        // eksternal (composer/node). Image tenant adalah image lokal (tidak
        // dipublikasikan) — jangan pernah di-pull.
        $image = (string) ($payload['Image'] ?? '');
        if (! in_array($image, self::ALLOWED_IMAGES, true)) {
            $this->pullImage($image);
        }

        $response = $this->request('POST', '/containers/create', $payload, [201], ['name' => $name]);
        $id = (string) ($response['Id'] ?? throw new DockerProxyException('Response create builder tanpa Id.'));

        try {
            $this->request('POST', '/containers/'.urlencode($id).'/start', null, [204, 304]);
            $exitCode = $this->waitContainer($id);
            $logs = $this->containerLogs($id, 500);

            return ['exit_code' => $exitCode, 'logs' => $logs, 'container_id' => $id];
        } finally {
            try {
                $this->removeContainer($id, true);
            } catch (DockerProxyException) {
                // Container builder harus hilang; kegagalan cleanup dicatat pemanggil bila perlu.
            }
        }
    }

    // ------------------------------------------------------------------
    // Networks
    // ------------------------------------------------------------------

    public function createNetwork(string $name, string $subnetCidr): string
    {
        $response = $this->request('POST', '/networks/create', [
            'Name' => $name,
            'Driver' => 'bridge',
            'EnableIPv6' => false,
            'Internal' => false,
            'IPAM' => [
                'Config' => [
                    ['Subnet' => $subnetCidr],
                ],
            ],
            'Options' => new \stdClass,
        ]);

        return (string) ($response['Id'] ?? throw new DockerProxyException('Response createNetwork tanpa Id.'));
    }

    public function deleteNetwork(string $idOrName): void
    {
        $this->request('DELETE', '/networks/'.urlencode($idOrName), null, [204, 404]);
    }

    /**
     * Pasang container yang sudah ada (mis. paas_caddy) ke network lain.
     * 409 = sudah terhubung, diperlakukan sebagai sukses (idempotent).
     */
    public function connectContainerToNetwork(string $networkIdOrName, string $containerIdOrName): void
    {
        try {
            $this->request('POST', '/networks/'.urlencode($networkIdOrName).'/connect', [
                'Container' => $containerIdOrName,
            ], [200, 201]);
        } catch (DockerProxyException $e) {
            // Docker engine: 403 "already exists in network" (podman compat:
            // 403 "is already connected to network" juga terbukti sesi #40;
            // versi lain 409). Ketiganya = sudah terhubung (idempotent).
            $alreadyConnected = $e->statusCode === 409
                || ($e->statusCode === 403 && (str_contains($e->responseBody, 'already exists in network')
                    || str_contains($e->responseBody, 'already connected')));

            if (! $alreadyConnected) {
                throw $e;
            }
        }
    }

    public function disconnectContainerFromNetwork(string $networkIdOrName, string $containerIdOrName): void
    {
        // API Docker: disconnect adalah POST (DELETE -> 405, terbukti sesi #29).
        // Podman compat kadang membalas 500 "is not connected to network"
        // padahal pemutusan sudah terjadi — untuk operasi idempotent ini
        // pesan itu diperlakukan sebagai sukses (terbukti sesi #29).
        try {
            $this->request('POST', '/networks/'.urlencode($networkIdOrName).'/disconnect', [
                'Container' => $containerIdOrName,
            ], [200, 204, 404]);
        } catch (DockerProxyException $e) {
            if (! str_contains($e->responseBody, 'not connected to network')) {
                throw $e;
            }
        }
    }

    // ------------------------------------------------------------------
    // Containers
    // ------------------------------------------------------------------

    /**
     * @param  array<string,mixed>  $payload  body create (hasil buildTenantSpec)
     */
    public function createContainer(string $name, array $payload, ?int $tenantId = null): string
    {
        $this->assertSafePayload($payload, $tenantId);

        $response = $this->request('POST', '/containers/create', $payload, [201], ['name' => $name]);

        return (string) ($response['Id'] ?? throw new DockerProxyException('Response createContainer tanpa Id.'));
    }

    public function startContainer(string $id): void
    {
        $this->request('POST', '/containers/'.urlencode($id).'/start', null, [204, 304]);
    }

    public function stopContainer(string $id, int $timeoutSeconds = 10): void
    {
        $this->request('POST', '/containers/'.urlencode($id).'/stop', null, [204, 304], ['t' => $timeoutSeconds]);
    }

    public function restartContainer(string $id, int $timeoutSeconds = 10): void
    {
        $this->request('POST', '/containers/'.urlencode($id).'/restart', null, [204], ['t' => $timeoutSeconds]);
    }

    public function removeContainer(string $id, bool $force = false): void
    {
        $this->request('DELETE', '/containers/'.urlencode($id), null, [204, 404], ['force' => $force ? '1' : '0']);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listContainers(bool $all = true): array
    {
        return $this->request('GET', '/containers/json', null, [200], ['all' => $all ? '1' : '0']);
    }

    /**
     * @return array<string,mixed>
     */
    public function inspectContainer(string $id): array
    {
        return $this->request('GET', '/containers/'.urlencode($id).'/json');
    }

    /**
     * @return array<string,mixed>
     */
    public function containerStats(string $id): array
    {
        return $this->request('GET', '/containers/'.urlencode($id).'/stats', null, [200], ['stream' => 'false']);
    }

    public function waitContainer(string $id): int
    {
        // Builder container (composer/artisan di HDD) bisa berjalan jauh
        // lebih lama dari timeout HTTP default 30 dtk — terbukti di smoke
        // deploy produksi (sesi #34). Izinkan sampai 660 dtk (> job timeout).
        $response = $this->request('POST', '/containers/'.urlencode($id).'/wait', null, [200], [], 660);

        return (int) ($response['StatusCode'] ?? -1);
    }

    public function containerLogs(string $id, int $tail = 200): string
    {
        $response = Http::baseUrl($this->baseUrl)
            ->accept('*/*')
            ->timeout(15)
            ->get('/containers/'.urlencode($id).'/logs', [
                'stdout' => '1',
                'stderr' => '1',
                'tail' => (string) $tail,
                'timestamps' => '0',
            ]);

        if (! $response->successful()) {
            throw new DockerProxyException('Logs container gagal (HTTP '.$response->status().')', $response->status(), $response->body());
        }

        return $response->body();
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private function tenantRoot(): string
    {
        return rtrim((string) config('paas.tenant_root', '/srv/paas'), '/');
    }

    /**
     * @return list<string>
     */
    private function tenantEnv(Project $project, Plan $plan): array
    {
        $env = [];

        foreach ((array) ($project->env_encrypted ?? []) as $key => $value) {
            $env[] = $key.'='.$value;
        }

        // Override per-plan di atas env tenant (dimiliki portal, bukan client).
        $env[] = 'PHP_FPM_PM_CONTROL=ondemand';
        $env[] = 'PHP_FPM_PM_MAX_CHILDREN='.$this->fpmMaxChildrenFor($plan);
        $env[] = 'PHP_MEMORY_LIMIT=128M';

        return $env;
    }

    private function fpmMaxChildrenFor(Plan $plan): int
    {
        // PRD bag. 4: Starter 256MB->3, Standard 384MB->4, Pro 512MB->5.
        return match (true) {
            $plan->ram_limit_mb >= 512 => 5,
            $plan->ram_limit_mb >= 384 => 4,
            default => 3,
        };
    }

    /**
     * @param  array<string,mixed>|null  $body
     * @param  list<int>  $okStatuses
     * @param  array<string,mixed>  $query
     * @return array<string,mixed>
     */
    private function request(string $method, string $path, ?array $body = null, array $okStatuses = [200, 201, 204], array $query = [], int $timeoutSeconds = 30): array
    {
        $http = Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->timeout($timeoutSeconds);

        /** @var Response $response */
        $response = $body === null
            ? $http->send($method, $path, ['query' => $query])
            : $http->send($method, $path, ['query' => $query, 'json' => $body]);

        if (! in_array($response->status(), $okStatuses, true)) {
            throw new DockerProxyException(
                "Docker proxy {$method} {$path} gagal (HTTP {$response->status()})",
                $response->status(),
                $response->body(),
            );
        }

        $decoded = $response->json();

        return is_array($decoded) ? $decoded : [];
    }
}

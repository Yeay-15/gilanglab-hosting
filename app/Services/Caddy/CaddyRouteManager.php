<?php

namespace App\Services\Caddy;

use App\Models\Project;
use App\Services\Caddy\Exceptions\CaddyAdminException;
use App\Services\Docker\DockerProxyClient;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Mengelola route HTTP Caddy lewat Admin API (PRD bag. 9).
 *
 * Strategi: GET seluruh daftar route server HTTP, manipulasi array di
 * sisi portal (satu penulis), PUT kembali. Route host spesifik selalu
 * disisipkan SEBELUM catch-all (`handle` tanpa match di Caddyfile dasar)
 * agar tidak tertelan fallback 404. Route /healthz tidak disentuh.
 */
class CaddyRouteManager
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly DockerProxyClient $docker,
    ) {}

    public static function fromConfig(): static
    {
        return new static(
            (string) config('paas.caddy_admin_url', 'http://caddy:2019'),
            DockerProxyClient::fromConfig(),
        );
    }

    /**
     * Pasang Caddy ke network tenant + daftarkan reverse-proxy route.
     */
    public function registerTenantRoute(Project $project): void
    {
        $this->attachCaddyToTenantNetwork($project);
        $this->upsertHostRoute(
            $this->subdomainHost($project),
            [[
                'handler' => 'reverse_proxy',
                'upstreams' => [
                    ['dial' => $project->container_name.':8080'],
                ],
            ]],
        );
    }

    public function registerSuspendedRoute(Project $project): void
    {
        $this->registerSuspendedHost($this->subdomainHost($project));
    }

    public function registerSuspendedHost(string $host): void
    {
        $this->upsertHostRoute(
            $host,
            [[
                'handler' => 'static_response',
                'status_code' => 503,
                'headers' => ['Content-Type' => ['text/html; charset=utf-8']],
                'body' => '<!doctype html><title>Suspended</title><h1>Project suspended</h1><p>Langganan project ini tidak aktif. Hubungi admin GilangLab Hosting.</p>',
            ]],
        );
    }

    public function removeTenantRoute(Project $project): void
    {
        $this->removeHostRoute($this->subdomainHost($project));
        $this->detachCaddyFromTenantNetwork($project);
    }

    public function upsertHostRoute(string $host, array $handlers): void
    {
        $routes = array_values(array_filter(
            $this->getRoutes(),
            fn (array $route) => ! $this->routeMatchesHost($route, $host),
        ));

        $newRoute = [
            'match' => [['host' => [$host]]],
            'handle' => $handlers,
        ];

        // Sisipkan sebelum catch-all pertama (route tanpa key "match").
        $insertAt = count($routes);
        foreach ($routes as $index => $route) {
            if (! array_key_exists('match', $route)) {
                $insertAt = $index;
                break;
            }
        }

        array_splice($routes, $insertAt, 0, [$newRoute]);
        $this->putRoutes($routes);
    }

    public function registerCustomDomainRoute(string $host, string $upstreamDial): void
    {
        $this->upsertHostRoute($host, [[
            'handler' => 'reverse_proxy',
            'upstreams' => [['dial' => $upstreamDial]],
        ]]);
    }

    public function removeHostRoute(string $host): void
    {
        $routes = array_values(array_filter(
            $this->getRoutes(),
            fn (array $route) => ! $this->routeMatchesHost($route, $host),
        ));

        $this->putRoutes($routes);
    }

    /**
     * @return list<string>
     */
    public function listHosts(): array
    {
        $hosts = [];
        foreach ($this->getRoutes() as $route) {
            foreach (($route['match'] ?? []) as $matcher) {
                foreach (($matcher['host'] ?? []) as $host) {
                    $hosts[] = $host;
                }
            }
        }

        return $hosts;
    }

    public function attachCaddyToTenantNetwork(Project $project): void
    {
        $this->docker->connectContainerToNetwork(
            $project->network_name,
            (string) config('paas.caddy_container_name', 'paas_caddy'),
        );
    }

    private function detachCaddyFromTenantNetwork(Project $project): void
    {
        $this->docker->disconnectContainerFromNetwork(
            $project->network_name,
            (string) config('paas.caddy_container_name', 'paas_caddy'),
        );
    }

    private function subdomainHost(Project $project): string
    {
        return $project->slug.'.gilanglab.web.id';
    }

    private function routeMatchesHost(array $route, string $host): bool
    {
        foreach (($route['match'] ?? []) as $matcher) {
            if (in_array($host, $matcher['host'] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function getRoutes(): array
    {
        $server = $this->serverName();
        $response = $this->send('GET', "/config/apps/http/servers/{$server}/routes");

        $routes = $response->json();

        return is_array($routes) ? array_values($routes) : [];
    }

    /**
     * @param  list<array<string,mixed>>  $routes
     */
    private function putRoutes(array $routes): void
    {
        $server = $this->serverName();
        // Admin API Caddy tidak menerima penggantian array routes di tempat:
        // PUT ke key yang sudah ada -> 409, POST ke /routes mengharapkan satu
        // route object untuk di-append (terbukti di siklus manual sesi #29).
        // Pola yang benar: ambil config penuh, ganti routes, POST /load.
        $config = $this->send('GET', '/config')->json();
        $config['apps']['http']['servers'][$server]['routes'] = $routes;
        $this->send('POST', '/load', $config);
    }

    private ?string $serverNameCache = null;

    private function serverName(): string
    {
        if ($this->serverNameCache !== null) {
            return $this->serverNameCache;
        }

        $response = $this->send('GET', '/config/apps/http/servers');
        $servers = $response->json();

        if (! is_array($servers) || $servers === []) {
            throw new CaddyAdminException('Admin API Caddy tidak mengembalikan daftar server HTTP.');
        }

        return $this->serverNameCache = (string) array_key_first($servers);
    }

    private function send(string $method, string $path, mixed $body = null): Response
    {
        $http = Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->timeout(10);

        $response = $body === null
            ? $http->send($method, $path)
            : $http->withBody(json_encode($body), 'application/json')->send($method, $path);

        if (! $response->successful()) {
            throw new CaddyAdminException(
                "Caddy Admin API {$method} {$path} gagal (HTTP {$response->status()})",
                $response->status(),
                $response->body(),
            );
        }

        return $response;
    }
}

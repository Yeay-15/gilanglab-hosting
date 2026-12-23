<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\Caddy\CaddyRouteManager;
use App\Services\Caddy\Exceptions\CaddyAdminException;
use App\Services\Docker\DockerProxyClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class CaddyRouteManagerTest extends TestCase
{
    /** @var list<array<string,mixed>> */
    private array $storedRoutes;

    private MockInterface $docker;

    private CaddyRouteManager $manager;

    private Project $project;

    private bool $adminApiFails = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storedRoutes = [
            [
                'match' => [['path' => ['/healthz']]],
                'handle' => [['handler' => 'static_response', 'status_code' => 200, 'body' => 'ok']],
                'terminal' => true,
            ],
            [
                'handle' => [['handler' => 'static_response', 'status_code' => 404, 'body' => 'not configured']],
                'terminal' => true,
            ],
        ];

        Http::fake(function (Request $request) {
            if ($this->adminApiFails) {
                return Http::response(['error' => 'boom'], 500);
            }
            if ($request->method() === 'GET' && str_ends_with($request->url(), '/config/apps/http/servers')) {
                return Http::response(['srv0' => ['listen' => [':8088']]], 200);
            }
            if ($request->method() === 'GET' && str_ends_with($request->url(), '/config')) {
                return Http::response([
                    'apps' => ['http' => ['servers' => ['srv0' => [
                        'listen' => [':8088'],
                        'routes' => $this->storedRoutes,
                    ]]]],
                ], 200);
            }
            if ($request->method() === 'GET') {
                return Http::response($this->storedRoutes, 200);
            }
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/load')) {
                $this->storedRoutes = $request->data()['apps']['http']['servers']['srv0']['routes'];

                return Http::response([], 200);
            }

            return Http::response([], 404);
        });

        $this->docker = Mockery::mock(DockerProxyClient::class);
        $this->manager = new CaddyRouteManager('http://caddy:2019', $this->docker);

        $this->project = new Project([
            'name' => 'Toko Uji', 'slug' => 'toko-uji',
            'container_name' => 'tenant_7_app', 'network_name' => 'tenant_7_net',
        ]);
        $this->project->id = 7;
    }

    private function hostsInRoutes(): array
    {
        $hosts = [];
        foreach ($this->storedRoutes as $route) {
            foreach (($route['match'] ?? []) as $matcher) {
                $hosts = array_merge($hosts, $matcher['host'] ?? []);
            }
        }

        return $hosts;
    }

    public function test_register_tenant_route_connects_caddy_and_inserts_before_catchall(): void
    {
        $this->docker->shouldReceive('connectContainerToNetwork')
            ->once()
            ->with('tenant_7_net', 'paas_caddy');

        $this->manager->registerTenantRoute($this->project);

        // healthz tetap pertama, route tenant sebelum catch-all 404.
        $this->assertSame('/healthz', $this->storedRoutes[0]['match'][0]['path'][0]);
        $this->assertContains('toko-uji.gilanglab.web.id', $this->hostsInRoutes());
        $this->assertArrayNotHasKey('match', $this->storedRoutes[count($this->storedRoutes) - 1]);

        $tenantRoute = collect($this->storedRoutes)->firstWhere(
            fn ($r) => in_array('toko-uji.gilanglab.web.id', $r['match'][0]['host'] ?? [], true)
        );
        $this->assertSame('tenant_7_app:8080', $tenantRoute['handle'][0]['upstreams'][0]['dial']);
    }

    public function test_reregister_same_host_replaces_instead_of_duplicating(): void
    {
        $this->docker->shouldReceive('connectContainerToNetwork')->twice();

        $this->manager->registerTenantRoute($this->project);
        $this->manager->registerTenantRoute($this->project);

        $count = collect($this->hostsInRoutes())->filter(fn ($h) => $h === 'toko-uji.gilanglab.web.id')->count();
        $this->assertSame(1, $count);
    }

    public function test_suspended_route_replaces_reverse_proxy_with_static_503(): void
    {
        $this->docker->shouldReceive('connectContainerToNetwork')->once();
        $this->manager->registerTenantRoute($this->project);

        $this->manager->registerSuspendedRoute($this->project);

        $route = collect($this->storedRoutes)->firstWhere(
            fn ($r) => in_array('toko-uji.gilanglab.web.id', $r['match'][0]['host'] ?? [], true)
        );
        $this->assertSame('static_response', $route['handle'][0]['handler']);
        $this->assertSame(503, $route['handle'][0]['status_code']);
        $this->assertStringContainsString('suspended', $route['handle'][0]['body']);
    }

    public function test_remove_tenant_route_removes_host_and_disconnects_caddy(): void
    {
        $this->docker->shouldReceive('connectContainerToNetwork')->once();
        $this->docker->shouldReceive('disconnectContainerFromNetwork')
            ->once()
            ->with('tenant_7_net', 'paas_caddy');

        $this->manager->registerTenantRoute($this->project);
        $this->manager->removeTenantRoute($this->project);

        $this->assertNotContains('toko-uji.gilanglab.web.id', $this->hostsInRoutes());
        $this->assertCount(2, $this->storedRoutes); // healthz + catch-all utuh
    }

    public function test_admin_api_error_throws_caddy_admin_exception(): void
    {
        $this->adminApiFails = true;

        $this->expectException(CaddyAdminException::class);
        $this->manager->listHosts();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}

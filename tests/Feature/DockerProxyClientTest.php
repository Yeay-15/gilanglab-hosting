<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Project;
use App\Models\Subscription;
use App\Services\Docker\DockerProxyClient;
use App\Services\Docker\Exceptions\DockerProxyException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class DockerProxyClientTest extends TestCase
{
    private DockerProxyClient $client;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        config(['paas.docker_api_url' => 'http://docker_socket_proxy:2375']);
        config(['paas.tenant_root' => '/srv/paas']);
        $this->client = DockerProxyClient::fromConfig();

        $plan = new Plan([
            'slug' => 'starter', 'name' => 'Starter',
            'ram_limit_mb' => 256, 'cpu_limit' => 0.50, 'disk_quota_mb' => 2048,
        ]);
        $plan->exists = true;
        $subscription = new Subscription(['status' => 'active']);
        $subscription->setRelation('plan', $plan);

        $this->project = new Project([
            'name' => 'Toko Uji',
            'slug' => 'toko-uji',
            'php_version' => '8.4',
            'container_name' => 'tenant_7_app',
            'network_name' => 'tenant_7_net',
            'env_encrypted' => ['APP_NAME' => 'Toko Uji', 'APP_KEY' => 'base64:abc'],
        ]);
        $this->project->id = 7;
        $this->project->setRelation('subscription', $subscription);
    }

    public function test_build_tenant_spec_matches_production_template(): void
    {
        $spec = $this->client->buildTenantSpec($this->project);

        $this->assertSame('gilanglab/laravel-tenant:8.4', $spec['Image']);

        $host = $spec['HostConfig'];
        $this->assertSame(256 * 1024 * 1024, $host['Memory']);
        $this->assertSame($host['Memory'], $host['MemorySwap'], 'MemorySwap wajib = Memory (ADR-08)');
        $this->assertSame(500_000_000, $host['NanoCpus']);
        $this->assertSame(100, $host['PidsLimit']);
        $this->assertContains('no-new-privileges:true', $host['SecurityOpt']);
        $this->assertSame('rw,exec,nosuid,nodev,mode=1777', $host['Tmpfs']['/run']);
        $this->assertSame([
            '/srv/paas/tenants/7/current:/var/www/html:ro',
            '/srv/paas/tenants/7/shared/.env:/var/www/html/.env:ro',
            '/srv/paas/tenants/7/shared/storage:/var/www/html/storage:rw',
        ], $host['Binds']);
        $this->assertSame('unless-stopped', $host['RestartPolicy']['Name']);

        $networks = array_keys($spec['NetworkingConfig']['EndpointsConfig']);
        $this->assertContains('tenant_7_net', $networks);
        $this->assertContains('paas_db_net', $networks);

        $this->assertContains('APP_KEY=base64:abc', $spec['Env']);
        $this->assertContains('PHP_FPM_PM_MAX_CHILDREN=3', $spec['Env']);
        $this->assertContains('PHP_FPM_PM_CONTROL=ondemand', $spec['Env']);
        $this->assertContains('PHP_MEMORY_LIMIT=128M', $spec['Env']);
    }

    public function test_fpm_max_children_follows_plan_tier(): void
    {
        foreach ([[256, 3], [384, 4], [512, 5]] as [$ram, $expected]) {
            $plan = $this->project->subscription->plan;
            $plan->ram_limit_mb = $ram;
            $spec = $this->client->buildTenantSpec($this->project);
            $this->assertContains('PHP_FPM_PM_MAX_CHILDREN='.$expected, $spec['Env'], "RAM {$ram} MB");
        }
    }

    public function test_assert_safe_payload_rejects_privileged(): void
    {
        $spec = $this->client->buildTenantSpec($this->project);
        $spec['HostConfig']['Privileged'] = true;

        $this->expectException(InvalidArgumentException::class);
        $this->client->assertSafePayload($spec, 7);
    }

    public function test_assert_safe_payload_rejects_unknown_image_and_swap_mismatch(): void
    {
        $spec = $this->client->buildTenantSpec($this->project);
        $spec['Image'] = 'evil:latest';

        try {
            $this->client->assertSafePayload($spec, 7);
            $this->fail('Image asing seharusnya ditolak.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $spec = $this->client->buildTenantSpec($this->project);
        $spec['HostConfig']['MemorySwap'] = $spec['HostConfig']['Memory'] * 2;

        $this->expectException(InvalidArgumentException::class);
        $this->client->assertSafePayload($spec, 7);
    }

    public function test_assert_safe_payload_rejects_bind_outside_tenant_allowlist(): void
    {
        $spec = $this->client->buildTenantSpec($this->project);
        $spec['HostConfig']['Binds'] = ['/etc:/var/www/html:ro'];

        try {
            $this->client->assertSafePayload($spec, 7);
            $this->fail('Bind di luar allowlist seharusnya ditolak.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $spec = $this->client->buildTenantSpec($this->project);
        $spec['HostConfig']['Binds'] = ['/srv/paas/tenants/7/current:/etc:ro'];

        $this->expectException(InvalidArgumentException::class);
        $this->client->assertSafePayload($spec, 7);
    }

    public function test_create_container_posts_validated_payload_to_proxy(): void
    {
        Http::fake([
            'docker_socket_proxy:2375/*' => Http::response(['Id' => 'abc123'], 201),
        ]);

        $id = $this->client->createContainer('tenant_7_app', $this->client->buildTenantSpec($this->project), 7);

        $this->assertSame('abc123', $id);
        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && str_contains($request->url(), 'docker_socket_proxy:2375/containers/create')
                && str_contains($request->url(), 'name=tenant_7_app')
                && ($request['HostConfig']['Tmpfs']['/run'] ?? null) === 'rw,exec,nosuid,nodev,mode=1777';
        });
    }

    public function test_create_network_sends_explicit_subnet(): void
    {
        Http::fake([
            'docker_socket_proxy:2375/*' => Http::response(['Id' => 'net123'], 201),
        ]);

        $id = $this->client->createNetwork('tenant_7_net', '10.77.128.112/28');

        $this->assertSame('net123', $id);
        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), '/networks/create')
                && $request['Name'] === 'tenant_7_net'
                && $request['IPAM']['Config'][0]['Subnet'] === '10.77.128.112/28';
        });
    }

    public function test_connect_container_to_network_treats_409_as_success(): void
    {
        Http::fake([
            'docker_socket_proxy:2375/*' => Http::response(['message' => 'container already exists in network'], 409),
        ]);

        $this->client->connectContainerToNetwork('tenant_7_net', 'paas_caddy');
        $this->addToAssertionCount(1); // tidak throw = sukses

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/networks/tenant_7_net/connect')
            && $request['Container'] === 'paas_caddy');
    }

    public function test_connect_treats_docker_403_already_exists_as_success(): void
    {
        Http::fake([
            'docker_socket_proxy:2375/*' => Http::response(['message' => 'endpoint with name paas_caddy already exists in network tenant_7_net'], 403),
        ]);

        $this->client->connectContainerToNetwork('tenant_7_net', 'paas_caddy');
        $this->addToAssertionCount(1); // Docker 403 already-exists = sukses idempotent
    }

    public function test_connect_treats_podman_403_already_connected_as_success(): void
    {
        Http::fake([
            'docker_socket_proxy:2375/*' => Http::response(['message' => 'container x is already connected to network tenant_7_net: network is already connected'], 403),
        ]);

        $this->client->connectContainerToNetwork('tenant_7_net', 'paas_caddy');
        $this->addToAssertionCount(1);
    }

    public function test_disconnect_container_from_network(): void
    {
        Http::fake([
            'docker_socket_proxy:2375/*' => Http::response([], 204),
        ]);

        $this->client->disconnectContainerFromNetwork('tenant_7_net', 'paas_caddy');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_contains($request->url(), '/networks/tenant_7_net/disconnect')
            && $request['Container'] === 'paas_caddy');
    }

    public function test_disconnect_treats_podman_not_connected_500_as_success(): void
    {
        Http::fake([
            'docker_socket_proxy:2375/*' => Http::response(['message' => 'container x is not connected to network y'], 500),
        ]);

        $this->client->disconnectContainerFromNetwork('tenant_7_net', 'paas_caddy');
        $this->addToAssertionCount(1); // tidak throw = sukses
    }

    public function test_start_long_running_pulls_creates_and_starts(): void
    {
        $calls = [];
        Http::fake(function (Request $request) use (&$calls) {
            $calls[] = $request->method().' '.$request->url();
            if (str_contains($request->url(), '/images/create')) {
                return Http::response([], 200);
            }
            if (str_contains($request->url(), '/containers/create')) {
                return Http::response(['Id' => 'fb1'], 201);
            }

            return Http::response([], 204);
        });

        $id = $this->client->startLongRunning('files_7', [
            'Image' => 'filebrowser/filebrowser:latest',
            'Cmd' => ['--root', '/srv', '--noauth'],
            'HostConfig' => [
                'Memory' => 128 * 1024 * 1024,
                'Binds' => ['/srv/paas/tenants/7/shared/storage/app:/srv:rw'],
            ],
        ], 7);

        $this->assertSame('fb1', $id);
        $this->assertStringContainsString('fromImage=filebrowser%2Ffilebrowser', $calls[0]);
        $this->assertStringContainsString('/containers/create?name=files_7', $calls[1]);
        $this->assertStringContainsString('/containers/fb1/start', $calls[2]);
    }

    public function test_proxy_error_throws_docker_proxy_exception(): void
    {
        Http::fake([
            'docker_socket_proxy:2375/*' => Http::response(['message' => 'no such container'], 404),
        ]);

        $this->expectException(DockerProxyException::class);
        $this->client->inspectContainer('missing');
    }
}

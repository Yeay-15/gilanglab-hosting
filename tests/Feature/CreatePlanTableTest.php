<?php

namespace Tests\Feature;

use App\Models\Plan;
use Database\Seeders\PlanSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreatePlanTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_seeder_creates_starter_standard_pro(): void
    {
        $this->seed(PlanSeeder::class);

        $this->assertDatabaseHas('plans', ['slug' => 'starter', 'ram_limit_mb' => 256]);
        $this->assertDatabaseHas('plans', ['slug' => 'standard', 'ram_limit_mb' => 384, 'allow_custom_domain' => true]);
        $this->assertDatabaseHas('plans', ['slug' => 'pro', 'ram_limit_mb' => 512, 'max_custom_domains' => 2]);
        $this->assertSame(3, Plan::count());
    }

    public function test_plan_slug_is_unique(): void
    {
        Plan::create([
            'slug' => 'starter', 'name' => 'Starter duplicate',
            'ram_limit_mb' => 256, 'cpu_limit' => 0.5, 'disk_quota_mb' => 2048,
        ]);

        $this->expectException(QueryException::class);
        Plan::create([
            'slug' => 'starter', 'name' => 'Starter again',
            'ram_limit_mb' => 256, 'cpu_limit' => 0.5, 'disk_quota_mb' => 2048,
        ]);
    }
}

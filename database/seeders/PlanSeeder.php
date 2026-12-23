<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        // Harga IDR masih PLACEHOLDER (PRD bag. 4 hanya menetapkan spesifikasi
        // teknis). Keputusan harga final ada di pemilik produk.
        $plans = [
            [
                'slug' => 'starter',
                'name' => 'Starter',
                'price_monthly_idr' => 15000, // TODO: keputusan pemilik
                'ram_limit_mb' => 256,
                'cpu_limit' => 0.50,
                'disk_quota_mb' => 2048,
                'max_projects' => 1,
                'allow_custom_domain' => false,
                'max_custom_domains' => 0,
                'allow_webhook' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'standard',
                'name' => 'Standard',
                'price_monthly_idr' => 35000, // TODO: keputusan pemilik
                'ram_limit_mb' => 384,
                'cpu_limit' => 0.75,
                'disk_quota_mb' => 5120,
                'max_projects' => 1,
                'allow_custom_domain' => true,
                'max_custom_domains' => 1,
                'allow_webhook' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'pro',
                'name' => 'Pro',
                'price_monthly_idr' => 75000, // TODO: keputusan pemilik
                'ram_limit_mb' => 512,
                'cpu_limit' => 1.00,
                'disk_quota_mb' => 10240,
                'max_projects' => 1,
                'allow_custom_domain' => true,
                'max_custom_domains' => 2,
                'allow_webhook' => true,
                'is_active' => true,
            ],
        ];

        foreach ($plans as $plan) {
            Plan::updateOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $fillable = [
        'slug', 'name', 'price_monthly_idr', 'ram_limit_mb', 'cpu_limit',
        'disk_quota_mb', 'max_projects', 'allow_custom_domain',
        'max_custom_domains', 'allow_webhook', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly_idr' => 'integer',
            'ram_limit_mb' => 'integer',
            'cpu_limit' => 'decimal:2',
            'disk_quota_mb' => 'integer',
            'max_projects' => 'integer',
            'allow_custom_domain' => 'boolean',
            'max_custom_domains' => 'integer',
            'allow_webhook' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}

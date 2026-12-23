<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    protected $fillable = [
        'user_id', 'plan_id', 'status', 'started_at', 'expires_at', 'payment_ref',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active'
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * Total RAM (MB) yang sudah dialokasikan subscription aktif & belum kedaluwarsa.
     */
    public static function allocatedRamMb(): int
    {
        return (int) static::query()
            ->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->where('subscriptions.status', 'active')
            ->where(fn ($q) => $q->whereNull('subscriptions.expires_at')
                ->orWhere('subscriptions.expires_at', '>', now()))
            ->sum('plans.ram_limit_mb');
    }

    /**
     * Apakah plan masih muat dalam budget RAM server (config/paas.php)?
     */
    public static function planFitsBudget(Plan $plan): bool
    {
        return static::allocatedRamMb() + $plan->ram_limit_mb <= (int) config('paas.ram_budget_mb', 2200);
    }
}

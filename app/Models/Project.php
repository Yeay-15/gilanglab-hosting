<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    protected $fillable = [
        'user_id', 'subscription_id', 'name', 'slug', 'php_version',
        'git_repo_url', 'git_branch', 'is_private_repo', 'deploy_key_public',
        'deploy_key_private_encrypted', 'webhook_secret_encrypted',
        'container_name', 'network_name', 'db_name', 'db_user',
        'db_password_encrypted', 'env_encrypted', 'active_release_id',
        'disk_used_mb', 'status', 'last_deployed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_private_repo' => 'boolean',
            'deploy_key_private_encrypted' => 'encrypted',
            'webhook_secret_encrypted' => 'encrypted',
            'db_password_encrypted' => 'encrypted',
            'env_encrypted' => 'encrypted:array',
            'disk_used_mb' => 'integer',
            'last_deployed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(ProjectDomain::class);
    }

    public function deployments(): HasMany
    {
        return $this->hasMany(Deployment::class)->latest();
    }

    public function backups(): HasMany
    {
        return $this->hasMany(Backup::class)->latest();
    }

    /**
     * Subnet /28 deterministik dari pool tenant 10.77.128.0/17 (HANDOFF bag. 3):
     * id 1 -> .16/28, id 2 -> .32/28, dst. Kapasitas 510 tenant.
     */
    public function networkSubnet(): string
    {
        $offset = $this->id * 16;

        return '10.77.'.(128 + intdiv($offset, 256)).'.'.($offset % 256).'/28';
    }
}

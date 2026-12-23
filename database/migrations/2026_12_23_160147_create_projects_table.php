<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Nullable: project draft boleh dibuat sebelum langganan diaktifkan admin.
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->enum('php_version', ['8.3', '8.4'])->default('8.3');
            $table->string('git_repo_url');
            $table->string('git_branch')->default('main');
            $table->boolean('is_private_repo')->default(false);
            $table->text('deploy_key_public')->nullable();
            $table->text('deploy_key_private_encrypted')->nullable();
            $table->text('webhook_secret_encrypted')->nullable();
            $table->string('container_name')->unique();
            $table->string('network_name')->unique();
            $table->string('db_name')->unique();
            $table->string('db_user')->unique();
            $table->text('db_password_encrypted')->nullable();
            $table->text('env_encrypted')->nullable();
            $table->unsignedBigInteger('active_release_id')->nullable();
            $table->unsignedInteger('disk_used_mb')->default(0);
            $table->string('status', 20)->default('draft'); // draft|building|running|stopped|failed|suspended
            $table->dateTime('last_deployed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};

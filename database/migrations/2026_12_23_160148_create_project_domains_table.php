<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('domain')->unique();
            $table->string('type', 20); // subdomain | custom
            $table->string('verification_token')->nullable();
            $table->string('cf_hostname_id')->nullable();
            $table->string('status', 20)->default('pending_dns'); // pending_dns|verifying|active|failed
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_domains');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->unsignedInteger('price_monthly_idr')->default(0);
            $table->unsignedSmallInteger('ram_limit_mb');
            $table->decimal('cpu_limit', 3, 2);
            $table->unsignedInteger('disk_quota_mb');
            $table->unsignedTinyInteger('max_projects')->default(1);
            $table->boolean('allow_custom_domain')->default(false);
            $table->unsignedTinyInteger('max_custom_domains')->default(0);
            $table->boolean('allow_webhook')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};

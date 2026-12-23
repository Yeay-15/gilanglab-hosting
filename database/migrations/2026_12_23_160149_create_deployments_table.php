<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deployments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('triggered_by', 20); // manual | webhook | rollback
            $table->string('commit_sha', 40)->nullable();
            $table->text('commit_message')->nullable();
            $table->string('release_path')->nullable();
            $table->string('status', 20)->default('queued'); // queued|running|success|failed|rolled_back
            $table->string('log_path')->nullable();
            $table->integer('exit_code')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deployments');
    }
};

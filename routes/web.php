<?php

use App\Http\Controllers\Admin\MonitoringController;
use App\Http\Controllers\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Admin\SubscriptionController as AdminSubscriptionController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDomainController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\Webhook\GithubWebhookController;
use App\Http\Controllers\Webhook\MidtransWebhookController;
use App\Models\Plan;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $plans = collect();
    try {
        $plans = Plan::where('is_active', true)->orderBy('ram_limit_mb')->get();
    } catch (Throwable) {
        // DB belum termigrasi (setup awal) — view memakai fallback statis.
    }

    return view('welcome', compact('plans'));
});

Route::get('/docs', fn () => view('docs'))->name('docs');

Route::post('/webhooks/github/{project:slug}', GithubWebhookController::class)
    ->name('webhooks.github');

Route::post('/webhooks/midtrans/notification', MidtransWebhookController::class)
    ->name('webhooks.midtrans');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'verified', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', fn () => view('admin.dashboard'))->name('dashboard');
        Route::get('/monitoring', [MonitoringController::class, 'index'])->name('monitoring');
        Route::get('/monitoring/data', [MonitoringController::class, 'data'])->name('monitoring.data');
        Route::get('/plans', [AdminPlanController::class, 'index'])->name('plans.index');
        Route::get('/plans/create', [AdminPlanController::class, 'create'])->name('plans.create');
        Route::post('/plans', [AdminPlanController::class, 'store'])->name('plans.store');
        Route::patch('/plans/{plan}', [AdminPlanController::class, 'toggleActive'])->name('plans.toggle');
        Route::get('/plans/{plan}/edit', [AdminPlanController::class, 'edit'])->name('plans.edit');
        Route::put('/plans/{plan}', [AdminPlanController::class, 'update'])->name('plans.update');
        Route::delete('/plans/{plan}', [AdminPlanController::class, 'destroy'])->name('plans.destroy');
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::patch('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
        Route::get('/subscriptions', [AdminSubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::post('/subscriptions/{subscription}/approve', [AdminSubscriptionController::class, 'approve'])->name('subscriptions.approve');
        Route::post('/subscriptions/{subscription}/suspend', [AdminSubscriptionController::class, 'suspend'])->name('subscriptions.suspend');
        Route::post('/subscriptions/{subscription}/extend', [AdminSubscriptionController::class, 'extend'])->name('subscriptions.extend');
    });

Route::middleware('auth')->group(function () {
    Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
    Route::get('/plans/{plan:slug}/checkout', fn (Plan $plan) => view('checkout', compact('plan')))->name('plans.checkout');
    Route::post('/plans/{plan:slug}/subscribe', [SubscriptionController::class, 'store'])->name('plans.subscribe');
    Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');

    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::patch('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::post('/projects/{project}/deploy', [ProjectController::class, 'deploy'])->name('projects.deploy');
    Route::post('/projects/{project}/backup', [ProjectController::class, 'backup'])->name('projects.backup');
    Route::get('/projects/{project}/filemanager', [ProjectController::class, 'fileManager'])->name('projects.filemanager');
    Route::post('/projects/{project}/filemanager/stop', [ProjectController::class, 'stopFileManager'])->name('projects.filemanager.stop');
    Route::post('/projects/{project}/export-db', [ProjectController::class, 'exportDb'])->name('projects.export-db');
    Route::post('/projects/{project}/deploy-key', [ProjectController::class, 'generateDeployKey'])->name('projects.deploy-key');
    Route::post('/projects/{project}/webhook-secret', [ProjectController::class, 'rotateWebhookSecret'])->name('projects.webhook-secret');
    Route::post('/projects/{project}/domains', [ProjectDomainController::class, 'store'])->name('projects.domains.store');
    Route::post('/projects/{project}/domains/{domain}/verify', [ProjectDomainController::class, 'verify'])->name('projects.domains.verify');
    Route::delete('/projects/{project}/domains/{domain}', [ProjectDomainController::class, 'destroy'])->name('projects.domains.destroy');
    Route::get('/projects/{project}/stats', [ProjectController::class, 'stats'])->name('projects.stats');
    Route::get('/projects/{project}/deployments/{deployment}/log', [ProjectController::class, 'deploymentLog'])->name('projects.deployments.log');
    Route::post('/projects/{project}/rollback/{deployment}', [ProjectController::class, 'rollback'])->name('projects.rollback');
    Route::get('/projects/{project}/app-log', [ProjectController::class, 'appLog'])->name('projects.app-log');
    Route::post('/projects/{project}/restart', [ProjectController::class, 'restart'])->name('projects.restart');
    Route::post('/projects/{project}/stop', [ProjectController::class, 'stop'])->name('projects.stop');
    Route::post('/projects/{project}/start', [ProjectController::class, 'start'])->name('projects.start');
    Route::put('/projects/{project}/env', [ProjectController::class, 'updateEnv'])->name('projects.env.update');
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Disk usage tenant tiap 15 menit (Fase 2D) — berat di HDD, jangan per request.
Schedule::command('paas:track-disk-usage')->everyFifteenMinutes();

// Backup harian 03:00 WIB (Fase 3A).
Schedule::command('paas:backup-daily')->dailyAt('03:00')->timezone('Asia/Jakarta');

// File manager on-demand dimatikan setelah idle 15 menit (Fase 3B).
Schedule::command('paas:cleanup-filemanagers')->everyFiveMinutes();

// Auto-suspend langganan kedaluwarsa + halaman Suspended (Fase 3C).
Schedule::command('paas:suspend-expired-subscriptions')->dailyAt('01:00')->timezone('Asia/Jakarta');

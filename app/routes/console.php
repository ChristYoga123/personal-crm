<?php

use App\Models\AcceptanceSubmission;
use App\Models\Ticket;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('acceptance:deemed', function () {
    $count = AcceptanceSubmission::processDeemedAcceptance();

    $this->info("{$count} pengajuan dianggap diterima.");
})->purpose('Tandai pengajuan penerimaan yang lewat batas waktu sebagai deemed accepted');

Schedule::command('acceptance:deemed')->everyFiveMinutes();

Artisan::command('tickets:auto-close', function () {
    $count = Ticket::processAutoClose();

    $this->info("{$count} tiket ditutup otomatis.");
})->purpose('Tutup tiket yang menunggu konfirmasi/info klien melewati batas waktu');

Schedule::command('tickets:auto-close')->everyFiveMinutes();

/*
 * Shared hosting has no supervisor: cron runs schedule:run every minute, which drains the queue (invitation emails, …)
 * and stops, so no worker is left running.
 */
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')->everyMinute()->withoutOverlapping();

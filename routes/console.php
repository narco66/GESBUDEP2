<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('reports:run-schedules')->hourly();
Schedule::command('workflow:sla-remind')->dailyAt('08:00');
Schedule::command('engagements:notify-expiring-reservations')->dailyAt('08:15');
Schedule::command('liquidations:notify-services-to-liquidate')->dailyAt('08:30');
Schedule::command('ordonnancements:notify-pending-charge')->dailyAt('08:45');
Schedule::command('payments:notify-to-reconcile')->dailyAt('09:00');
Schedule::command('tiers:notify-expiring-documents')->dailyAt('07:30');
Schedule::command('bank:sync')->dailyAt('06:00');
Schedule::command('erp:sync')->dailyAt('07:00');
Schedule::command('monitoring:scan')->dailyAt('05:30');
Schedule::command('needs:notify-correction-due')->dailyAt('08:05');
Schedule::command('habilitations:notify-expiring-delegations')->dailyAt('07:45');

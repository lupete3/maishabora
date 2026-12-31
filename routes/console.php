<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('check:overdue-repayments')->dailyAt('19:00')->withoutOverlapping();
Schedule::command('term-deposits:accrue-monthly-interest')->dailyAt('00:05')->withoutOverlapping();

// Sans effet hors fin de mois ; en production, c'est l'adresse /cron/sauvegarde qui l'appelle
Schedule::command('captures:fin-de-mois')->hourly()->withoutOverlapping();
Schedule::command('totaux:jour')->hourly()->withoutOverlapping();

// Notifications de l'application mobile
Schedule::command('mobile:remind-repayments')->dailyAt('08:00')->withoutOverlapping();
Schedule::command('mobile:send-push')->everyMinute()->withoutOverlapping(10);

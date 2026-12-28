<?php

use App\Services\Backup;
use App\Services\DailyTasks;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('app:daily', function (DailyTasks $tasks) {
    $tasks->daily();
    $this->info('Daily tasks done.');
})->purpose('Expire listings, extend rent schedules, send rent and agreement alerts');

Artisan::command('app:minutely', fn (DailyTasks $tasks) => $tasks->minutely())->purpose('Follow-up and site visit alerts');

Artisan::command('db:backup', function (Backup $backup) {
    $this->info('Saved '.$backup->run());
})->purpose('Write a compressed database backup and keep the latest 14');

Schedule::command('app:minutely')->everyMinute()->withoutOverlapping();
Schedule::command('app:daily')->dailyAt('09:00');
Schedule::command('db:backup')->dailyAt('02:00');
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping();

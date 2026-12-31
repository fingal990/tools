<?php

use App\Support\Admin\MailDiagnostics;
use App\Support\Stats\Stats;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Heartbeat: proves the cron entry runs. 店铺设置 → 邮件与安全 shows its age, and admins who may
// open the settings see a warning on every admin page when it stops (MailDiagnostics::queueHealth()).
Schedule::call(fn () => Cache::forever(MailDiagnostics::HEARTBEAT_KEY, now()->toIso8601String()))
    ->everyMinute()
    ->name('cron-heartbeat');

/*
| Shared hosting has no long-running queue worker. A single cron entry
| (`* * * * * php artisan schedule:run`) drains the queue once a minute.
*/
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping();

// Deletes guest carts that have not been touched for 30 days.
Schedule::command('model:prune')->daily();

// Bank transfer payment reminders, then auto-cancel of unpaid orders past their deadline (with e-mails).
Schedule::command('orders:expire-unpaid')->everyFiveMinutes()->withoutOverlapping();

// The European Central Bank publishes new reference rates on working days around 16:00 CET.
Schedule::command('currency:update-rates')->dailyAt('17:00')->timezone('Europe/Berlin');

// 工作台 → 访问统计: daily totals of the finished day (statistics time zone, Beijing by default),
// then details older than 90 days are deleted. Without cron the page still works (it adds up
// the details itself), but nothing is ever deleted.
Schedule::command('stats:rollup')->dailyAt('00:20')->timezone(Stats::timezone())->withoutOverlapping();
Schedule::command('stats:prune')->hourly()->withoutOverlapping();

// MaxMind recommends checking for a new GeoLite2 release every day: the check is a free HEAD
// request, the ~4 MB file is only downloaded when it changed (about twice a week).
Schedule::command('stats:update-geoip')->dailyAt('03:30')->timezone(Stats::timezone())->withoutOverlapping();

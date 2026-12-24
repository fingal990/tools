<?php

use Illuminate\Support\Facades\Schedule;

/*
| Shared hosting has no long-running queue worker. A single cron entry
| (`* * * * * php artisan schedule:run`) drains the queue once a minute.
*/
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping();

// Deletes guest carts that have not been touched for 30 days.
Schedule::command('model:prune')->daily();

Schedule::command('orders:expire-unpaid')->everyFiveMinutes()->withoutOverlapping();

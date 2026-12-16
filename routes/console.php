<?php

use Illuminate\Support\Facades\Schedule;

// Runs through `php artisan schedule:run` (cron every minute on the server).
Schedule::command('cooltek:refresh-warranties')->dailyAt('00:10');

// Job alarms: rings the jobs whose alarm is due, and repeats unanswered ones. Also tells the
// admins' phones about customers' new booking requests.
Schedule::command('cooltek:ring-alarms')->everyMinute()->withoutOverlapping(5);

// Privacy: deletes activity-log IP addresses older than 90 days. Hourly, so it also runs on a
// host that sleeps at night (the free demo host).
Schedule::command('cooltek:clear-old-ips')->hourly();

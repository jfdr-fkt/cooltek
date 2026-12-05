<?php

use Illuminate\Support\Facades\Schedule;

// Runs through `php artisan schedule:run` (cron every minute on the server).
Schedule::command('cooltek:refresh-warranties')->dailyAt('00:10');

<?php

namespace App\Console\Commands;

use App\Services\AlarmService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cooltek:ring-alarms')]
#[Description('Send the job alarms that are due (runs every minute)')]
class RingJobAlarms extends Command
{
    public function handle(AlarmService $alarms): int
    {
        $count = $alarms->ringDue();

        if ($count > 0) {
            $this->components->info("{$count} job alarms sent.");
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\AlarmService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cooltek:ring-alarms')]
#[Description('Send the job alarms that are due, the coming ones to the staff apps, and new booking requests to the admins (runs every minute)')]
class RingJobAlarms extends Command
{
    public function handle(AlarmService $alarms): int
    {
        $count = $alarms->ringDue();

        if ($count > 0) {
            $this->components->info("{$count} job alarms sent.");
        }

        // After ringing, so an alarm that just rang is no longer on a phone's list of coming ones.
        $phones = $alarms->syncPhones();

        if ($phones > 0) {
            $this->components->info("Coming alarms sent to {$phones} staff ".str('app')->plural($phones).'.');
        }

        $requests = $alarms->tellAdminsAboutNewRequests();

        if ($requests > 0) {
            $this->components->info("{$requests} new booking ".str('request')->plural($requests)." sent to the admins' phones.");
        }

        return self::SUCCESS;
    }
}

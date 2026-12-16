<?php

namespace App\Console\Commands;

use App\Services\PrivacyService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cooltek:clear-old-ips')]
#[Description('Delete the IP addresses in the activity log once they are older than the privacy limit (90 days)')]
class ClearOldIpAddresses extends Command
{
    public function handle(PrivacyService $privacy): int
    {
        $count = $privacy->clearOldIpAddresses();
        $this->components->info("{$count} IP addresses deleted from the activity log.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\WarrantyService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cooltek:refresh-warranties')]
#[Description('Mark warranties whose end date has passed as expired')]
class RefreshWarrantyStatuses extends Command
{
    public function handle(WarrantyService $warranties): int
    {
        $count = $warranties->refreshStatuses();
        $this->components->info("{$count} warranties marked expired.");

        return self::SUCCESS;
    }
}

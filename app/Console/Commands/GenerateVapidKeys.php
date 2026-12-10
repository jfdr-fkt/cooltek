<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

#[Signature('cooltek:vapid {--show : Print the keys as .env lines instead of writing them}')]
#[Description('Generate the Web Push keys that let job alarms reach staff phones (VAPID_PUBLIC_KEY, VAPID_PRIVATE_KEY)')]
class GenerateVapidKeys extends Command
{
    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();
        $lines = 'VAPID_PUBLIC_KEY='.$keys['publicKey'].PHP_EOL.'VAPID_PRIVATE_KEY='.$keys['privateKey'];

        if ($this->option('show')) {
            $this->line($lines);

            return self::SUCCESS;
        }

        $path = $this->laravel->environmentFilePath();
        $env = (string) file_get_contents($path);

        if (preg_match('/^VAPID_PRIVATE_KEY=.+$/m', $env) === 1) {
            $this->components->warn('VAPID keys are already set. New keys would turn off alarms on every phone set up so far.');

            return self::FAILURE;
        }

        $env = preg_replace('/^VAPID_(PUBLIC|PRIVATE)_KEY=\s*$/m', '', $env) ?? $env;
        file_put_contents($path, rtrim($env).PHP_EOL.$lines.PHP_EOL);
        $this->components->info('VAPID keys written to .env.');

        return self::SUCCESS;
    }
}

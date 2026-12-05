<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cooltek:key {--show : Print the key instead of writing it to .env}')]
#[Description('Generate the secret key used to hash phone numbers for lookups (BLIND_INDEX_KEY)')]
class GenerateBlindIndexKey extends Command
{
    public function handle(): int
    {
        $key = bin2hex(random_bytes(32));

        if ($this->option('show')) {
            $this->line($key);

            return self::SUCCESS;
        }

        $path = $this->laravel->environmentFilePath();
        $env = (string) file_get_contents($path);

        if (preg_match('/^BLIND_INDEX_KEY=.+$/m', $env) === 1) {
            $this->components->warn('BLIND_INDEX_KEY is already set. Changing it breaks phone lookups for existing customers.');

            return self::FAILURE;
        }

        $env = preg_match('/^BLIND_INDEX_KEY=$/m', $env) === 1
            ? preg_replace('/^BLIND_INDEX_KEY=$/m', 'BLIND_INDEX_KEY='.$key, $env)
            : rtrim($env).PHP_EOL.'BLIND_INDEX_KEY='.$key.PHP_EOL;

        file_put_contents($path, $env);
        $this->components->info('BLIND_INDEX_KEY written to .env.');

        return self::SUCCESS;
    }
}

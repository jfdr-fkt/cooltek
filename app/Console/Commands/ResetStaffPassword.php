<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\PhoneNumber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Recovery from the server console: gives a staff account a new temporary
 * password (shown once) when nobody can log in, e.g. the only administrator
 * forgot their password. Needs shell access to the server, so it is not
 * reachable from the web.
 */
#[Signature('cooltek:reset-password {number? : Staff login number, e.g. 09170000001} {--all : Reset every active staff account}')]
#[Description('Give a staff account a new one-time temporary password')]
class ResetStaffPassword extends Command
{
    public function handle(): int
    {
        $query = User::query()->active()->orderBy('user_id');

        if (! $this->option('all')) {
            $number = PhoneNumber::normalize((string) $this->argument('number'));

            if (! PhoneNumber::isValid($number)) {
                $this->components->error('Give a staff login number (09XXXXXXXXX) or use --all.');

                return self::FAILURE;
            }

            $query->where('contact_number', $number);
        }

        $users = $query->get();

        if ($users->isEmpty()) {
            $this->components->error('No active staff account found.');

            return self::FAILURE;
        }

        $rows = $users->map(function (User $user): array {
            $temporary = $user->resetToTemporaryPassword();
            ActivityLogger::log('staff.password_reset_console', 'staff', $user->user_id);

            return [$user->full_name, $user->role->label(), $user->contact_number, $temporary];
        });

        $this->components->warn('Temporary passwords (shown once; each must be changed at the next login):');
        $this->table(['Name', 'Role', 'Login number', 'Temporary password'], $rows->all());

        return self::SUCCESS;
    }
}

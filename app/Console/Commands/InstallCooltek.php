<?php

namespace App\Console\Commands;

use App\Enums\RecordStatus;
use App\Enums\UserRole;
use App\Models\ServiceArea;
use App\Models\ServiceType;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\PhoneNumber;
use App\Support\TemporaryPassword;
use Database\Seeders\BarangaySeeder;
use Database\Seeders\ServiceAreaSeeder;
use Database\Seeders\ServiceTypeSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * First start of a real installation (README, "Going live"): adds the starter lists (service areas with
 * their barangays, service types) and the first administrator, each only when there is none yet, so
 * running it again never undoes changes made on the admin pages.
 *
 * The temporary password is shown once on the console, never written to a log. The administrator
 * then adds the other staff on the Staff page. (The fictional StaffSeeder accounts are for the demo.)
 */
#[Signature('cooltek:install
    {--name= : Full name of the first administrator}
    {--number= : Their mobile number (09XXXXXXXXX), used to log in}')]
#[Description('Set up a new installation: starter lists and the first administrator')]
class InstallCooltek extends Command
{
    public function handle(): int
    {
        $this->addStarterLists();

        if (User::active()->where('role', UserRole::Admin)->exists()) {
            $this->components->info('An administrator already exists. Add other staff on the Staff page. Forgotten password: php artisan cooltek:reset-password {number}');

            return self::SUCCESS;
        }

        return $this->addFirstAdministrator();
    }

    private function addStarterLists(): void
    {
        if (ServiceArea::query()->doesntExist()) {
            $this->callSilently('db:seed', ['--class' => ServiceAreaSeeder::class, '--force' => true]);
            $this->callSilently('db:seed', ['--class' => BarangaySeeder::class, '--force' => true]);
            $this->components->info('Service areas and their barangays added.');
        }

        if (ServiceType::query()->doesntExist()) {
            $this->callSilently('db:seed', ['--class' => ServiceTypeSeeder::class, '--force' => true]);
            $this->components->info('Service types added.');
        }
    }

    private function addFirstAdministrator(): int
    {
        $data = [
            'full_name' => trim((string) ($this->option('name') ?? $this->ask('Full name of the first administrator'))),
            'contact_number' => PhoneNumber::normalize((string) ($this->option('number') ?? $this->ask('Their mobile number (09XXXXXXXXX), used to log in'))),
        ];

        $validator = Validator::make($data, [
            'full_name' => ['required', 'string', 'min:2', 'max:100'],
            'contact_number' => ['required', 'regex:'.PhoneNumber::PATTERN, Rule::unique('users', 'contact_number')],
        ], ['contact_number.regex' => 'Enter an 11-digit mobile number (09XXXXXXXXX).']);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $temporary = TemporaryPassword::generate();

        $user = User::create($data + [
            'role' => UserRole::Admin,
            'password_hash' => $temporary,
            'status' => RecordStatus::Active,
            'must_change_password' => true,
        ]);

        ActivityLogger::log('staff.created_console', 'staff', $user->user_id, null, ['role' => $user->role]);

        $this->components->warn('Temporary password (shown once; it must be changed at the first login):');
        $this->table(['Name', 'Login number', 'Temporary password'], [[$user->full_name, $user->contact_number, $temporary]]);

        return self::SUCCESS;
    }
}

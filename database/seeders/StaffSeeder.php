<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Database\Seeder;

/**
 * Starter staff accounts matching the organizational chart (Figure 2.1): 2 admins, 3 technicians.
 *
 * Names and mobile numbers are fictional placeholders (no real staff data in Git):
 * change them on the Staff accounts page after the first login.
 * No password is stored in the code. Each account gets a random temporary
 * password, printed once in the console, and must change it at the first login.
 */
class StaffSeeder extends Seeder
{
    public function run(): void
    {
        $staff = [
            ['full_name' => 'Maria Santos', 'contact_number' => '09170000001', 'role' => 'admin'],
            ['full_name' => 'Ramon Dela Cruz', 'contact_number' => '09170000002', 'role' => 'admin'],
            ['full_name' => 'Jose Reyes', 'contact_number' => '09170000003', 'role' => 'technician'],
            ['full_name' => 'Mark Villanueva', 'contact_number' => '09170000004', 'role' => 'technician'],
            ['full_name' => 'Carlo Mendoza', 'contact_number' => '09170000005', 'role' => 'technician'],
        ];

        $rows = [];

        foreach ($staff as $person) {
            if (User::where('contact_number', $person['contact_number'])->exists()) {
                continue;
            }

            $password = TemporaryPassword::generate();

            User::create($person + [
                'password_hash' => $password,
                'status' => 'active',
                'must_change_password' => true,
            ]);

            $rows[] = [$person['full_name'], $person['role'], $person['contact_number'], $password];
        }

        if ($rows !== [] && $this->command) {
            $this->command->warn('Temporary staff passwords (shown once; each must be changed at first login):');
            $this->command->table(['Name', 'Role', 'Login number', 'Temporary password'], $rows);
            $this->command->line('Lost them? Run: php artisan cooltek:reset-password {number}');
        }
    }
}

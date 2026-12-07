<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DemoEmployeesSeeder extends Seeder
{
    public function run(): void
    {
        if (! config('workshop.demo_enabled')) {
            return;
        }

        DB::transaction(function () {
            $password = config('workshop.demo_password');
            foreach (config('workshop.demo_accounts') as $email => $employee) {
                $user = User::firstOrNew(['email' => $email]);
                $previous = config('workshop.legacy_demo_emails')[$email] ?? null;

                if (! $user->exists && $previous !== null) {
                    // Predstavitveni račun preimenujemo in tako ohranimo njegov ID.
                    $user = User::where('email', $previous)->first() ?? $user;
                }
                $user->forceFill([...$employee, 'email' => $email]);

                if (! $user->exists || ! Hash::check($password, $user->password)) {
                    $user->password = $password;
                }
                $user->save();
            }
        });
    }
}

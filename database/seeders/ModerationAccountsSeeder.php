<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Identity\Enums\AccountType;
use App\Modules\Identity\Enums\PlatformLocale;
use App\Modules\Identity\Enums\PlatformRole;
use App\Modules\Identity\Enums\UserStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ModerationAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            'admin-test@dialog.test' => 'Test Admin',
            'moderator-test@dialog.test' => 'Test Moderator',
        ];

        $passwords = DB::transaction(function () use ($accounts): array {
            $passwords = [];

            foreach ($accounts as $email => $name) {
                $password = Str::random(32);
                $user = User::firstOrCreate(['email' => $email], [
                    'name' => $name,
                    'password' => $password,
                    'locale' => PlatformLocale::UZ,
                    'account_type' => AccountType::BUSINESS,
                    'platform_role' => PlatformRole::ADMIN,
                    'status' => UserStatus::ACTIVE,
                ]);

                $passwords[$email] = $user->wasRecentlyCreated ? $password : null;
            }

            return $passwords;
        });

        foreach ($passwords as $email => $password) {
            if ($password === null) {
                $this->command->warn("{$email} already exists. Skipped.");

                continue;
            }

            $this->command->info("{$email} password: {$password}");
        }
    }
}

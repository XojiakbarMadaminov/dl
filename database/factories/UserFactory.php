<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Identity\Enums\AccountType;
use App\Modules\Identity\Enums\PlatformLocale;
use App\Modules\Identity\Enums\PlatformRole;
use App\Modules\Identity\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'locale' => PlatformLocale::UZ,
            'account_type' => AccountType::BUSINESS,
            'platform_role' => PlatformRole::USER,
            'status' => UserStatus::ACTIVE,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function participant(): static
    {
        return $this->state(['account_type' => AccountType::PARTICIPANT]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'platform_role' => PlatformRole::ADMIN,
        ]);
    }
}

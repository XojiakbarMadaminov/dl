<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\PlatformRole;
use Database\Seeders\ModerationAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModerationAccountsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_printed_credentials_still_work_after_rerunning_the_seeder(): void
    {
        $arguments = ['--class' => ModerationAccountsSeeder::class];
        $this->assertSame(0, Artisan::call('db:seed', $arguments));
        $output = Artisan::output();

        $this->artisan('db:seed', $arguments)
            ->expectsOutput('admin-test@dialog.test already exists. Skipped.')
            ->expectsOutput('moderator-test@dialog.test already exists. Skipped.')
            ->assertSuccessful();
        $this->assertDatabaseCount('users', 2);

        foreach (['admin-test@dialog.test', 'moderator-test@dialog.test'] as $email) {
            $pattern = '/'.preg_quote($email, '/').' password: ([A-Za-z0-9]{32})/';
            $this->assertSame(1, preg_match($pattern, $output, $matches));

            $this->postJson('/api/v1/auth/login', [
                'email' => $email,
                'password' => $matches[1],
            ])->assertOk()->assertJsonPath('user.platform_role', 'admin');
        }
    }

    public function test_an_existing_user_is_not_promoted_or_given_a_new_password(): void
    {
        $user = User::factory()->create(['email' => 'moderator-test@dialog.test']);
        $originalPassword = $user->password;

        $this->assertSame(0, Artisan::call('db:seed', ['--class' => ModerationAccountsSeeder::class]));
        $this->assertStringContainsString('moderator-test@dialog.test already exists. Skipped.', Artisan::output());

        $user->refresh();
        $this->assertSame(PlatformRole::USER, $user->platform_role);
        $this->assertSame($originalPassword, $user->password);
    }
}

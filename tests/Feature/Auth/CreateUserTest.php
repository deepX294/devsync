<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_user_with_a_hashed_password(): void
    {
        $this->createUser('correct-horse-battery', 'correct-horse-battery', exitCode: 0);

        $user = User::sole();
        $this->assertNotSame('correct-horse-battery', $user->password);
        $this->assertTrue(Hash::check('correct-horse-battery', $user->password));
    }

    public function test_it_rejects_short_or_mismatched_passwords(): void
    {
        $this->createUser('short', 'short', exitCode: 1);
        $this->createUser('correct-horse-battery', 'something-different', exitCode: 1);

        $this->assertDatabaseEmpty('users');
    }

    private function createUser(string $password, string $confirmation, int $exitCode): void
    {
        $this->artisan('user:create')
            ->expectsQuestion('Name', 'Test')
            ->expectsQuestion('Email', 'test@example.com')
            ->expectsQuestion('Password (at least 12 characters, hidden while typing)', $password)
            ->expectsQuestion('Repeat password', $confirmation)
            ->assertExitCode($exitCode)
            ->run();
    }
}

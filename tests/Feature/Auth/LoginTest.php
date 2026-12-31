<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('privateRoutes')]
    public function test_guests_are_sent_to_the_login_page(string $method, string $uri): void
    {
        $this->call($method, $uri)->assertRedirect('/login');
    }

    public static function privateRoutes(): array
    {
        return [
            ['GET', '/dashboard'],
            ['GET', '/issues'],
            ['GET', '/activity'],
            ['GET', '/sync'],
            ['POST', '/sync'],
            ['POST', '/repository'],
            ['POST', '/sync-runs/1/retry'],
            ['POST', '/webhook-deliveries/1/retry'],
        ];
    }

    public function test_a_user_can_log_in_and_gets_a_new_session_id(): void
    {
        $user = User::factory()->create();
        $this->get('/login')->assertOk();
        $oldSessionId = session()->getId();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldSessionId, session()->getId());
    }

    public function test_wrong_password_and_unknown_email_show_the_same_error(): void
    {
        $user = User::factory()->create();
        $error = ['email' => 'These credentials do not match our records.'];

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors($error);
        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong'])->assertSessionHasErrors($error);

        $this->assertGuest();
    }

    public function test_the_sixth_attempt_in_a_minute_is_blocked_even_with_the_right_password(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
    }

    public function test_a_user_can_log_out(): void
    {
        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
    }
}

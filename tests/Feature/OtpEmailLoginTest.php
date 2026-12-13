<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OtpEmailLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_otp_is_saved_verified_and_allows_email_login(): void
    {
        config([
            'services.brevo.api_key' => 'test-api-key',
            'services.brevo.sender_email' => 'verified@example.test',
        ]);
        Http::fake([
            'api.brevo.com/v3/smtp/email' => Http::response([], 201),
        ]);

        $this->withHeader('Origin', 'http://localhost:3000')
            ->postJson('/api/register', [
                'name' => 'Pelanggan Baru',
                'email' => 'baru@example.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertCreated()
            ->assertJsonMissingPath('user.otp_code');

        $user = User::where('email', 'baru@example.test')->firstOrFail();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $user->otp_code);
        $otp = $user->otp_code;

        $this->postJson('/api/verify-otp', [
            'email' => $user->email,
            'otp' => $otp,
        ])->assertOk();

        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->withHeader('Origin', 'http://localhost:3000')
            ->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'password123',
            ])
            ->assertOk()
            ->assertJsonMissingPath('token')
            ->assertJsonMissingPath('user.otp_code');

        $this->assertAuthenticatedAs($user);
        Http::assertSent(
            fn (ClientRequest $request) => $request->url() === 'https://api.brevo.com/v3/smtp/email'
            && $request['sender']['email'] === 'verified@example.test'
            && $request['to'][0]['email'] === 'baru@example.test',
        );
    }

    public function test_registration_fails_when_otp_email_is_not_configured(): void
    {
        config([
            'services.brevo.api_key' => null,
            'services.brevo.sender_email' => null,
        ]);

        $this->postJson('/api/register', [
            'name' => 'Pelanggan Baru',
            'email' => 'baru@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'baru@example.test']);
        Http::assertNothingSent();
    }

    public function test_email_login_requires_a_registered_and_verified_account(): void
    {
        $this->postJson('/api/login', [
            'email' => 'belum-terdaftar@example.test',
            'password' => 'password123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        User::create([
            'name' => 'Pelanggan Belum Verifikasi',
            'email' => 'belum-verifikasi@example.test',
            'password' => Hash::make('password123'),
            'role' => 'customer',
        ]);

        $this->postJson('/api/login', [
            'email' => 'belum-verifikasi@example.test',
            'password' => 'password123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_logged_in_customer_remains_authenticated_for_following_requests(): void
    {
        $user = User::create([
            'name' => 'Pelanggan Uji',
            'email' => 'pelanggan@example.test',
            'password' => Hash::make('password123'),
            'role' => 'customer',
        ]);
        $user->markEmailAsVerified();

        $this->withHeader('Origin', 'http://localhost:3000')
            ->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'password123',
            ])
            ->assertOk();

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', $user->email);
    }

    public function test_customer_can_logout_from_a_sanctum_browser_session(): void
    {
        $user = User::create([
            'name' => 'Pelanggan Uji',
            'email' => 'pelanggan@example.test',
            'password' => Hash::make('password123'),
            'role' => 'customer',
        ]);
        $user->markEmailAsVerified();

        $this->withHeader('Origin', 'http://localhost:3000')
            ->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'password123',
            ])->assertOk();

        $this->postJson('/api/logout')->assertOk();
        $this->assertGuest('web');
        Auth::forgetGuards();
        $this->getJson('/api/user')->assertUnauthorized();
    }
}

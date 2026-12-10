<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

class GoogleAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_redirect_reports_missing_configuration(): void
    {
        config([
            'services.frontend_url' => 'http://localhost:3000',
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
            'services.google.redirect' => null,
        ]);

        $this->get('/auth/google/redirect')
            ->assertRedirect('http://localhost:3000/auth/callback?error=google_unconfigured');
    }

    public function test_google_login_requires_email_code_before_issuing_token(): void
    {
        $this->configureGoogle();
        $this->mockGoogleUser('google-subject', 'google@example.test', true);

        $response = $this->get('/auth/google/callback?state=state&code=authorization-code');

        $response->assertRedirect();
        $this->assertStringStartsWith(
            'http://localhost:3000/auth/callback#challenge=',
            $response->headers->get('Location'),
        );
        $challenge = substr(
            $response->headers->get('Location'),
            strlen('http://localhost:3000/auth/callback#challenge='),
        );

        $user = User::where('email', 'google@example.test')->firstOrFail();
        $this->assertSame('customer', $user->role);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-subject',
        ]);
        $this->assertDatabaseCount('login_events', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertSentToBrevo($user);

        $this->withHeader('Origin', 'http://localhost:3000')
            ->postJson('/api/google/verification/verify', [
            'challenge' => $challenge,
            'code' => $this->sentGoogleCode(),
        ])->assertOk()->assertJsonMissingPath('token')
            ->assertJsonPath('user.id', $user->id);

        $this->assertAuthenticatedAs($user);

        $this->assertDatabaseHas('login_events', [
            'user_id' => $user->id,
            'provider' => 'google',
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_google_login_links_verified_email_to_existing_account(): void
    {
        $user = User::create([
            'name' => 'Admin Lokal',
            'email' => 'admin@example.test',
            'password' => 'hashed-password',
            'role' => 'admin',
            'email_verified_at' => null,
        ]);
        $this->configureGoogle();
        $this->mockGoogleUser('admin-google-subject', 'admin@example.test', true);

        $this->get('/auth/google/callback?state=state&code=authorization-code')
            ->assertRedirect();

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'admin-google-subject',
        ]);
        $this->assertSame('admin', $user->fresh()->role);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertSentToBrevo($user);
    }

    public function test_google_login_rejects_unverified_email(): void
    {
        $this->configureGoogle();
        $this->mockGoogleUser('unverified-subject', 'unverified@example.test', false);

        $this->get('/auth/google/callback?state=state&code=authorization-code')
            ->assertRedirect('http://localhost:3000/auth/callback?error=google_email_unverified');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('login_events', 0);
        Http::assertNothingSent();
    }

    public function test_google_login_cannot_bypass_verification_after_email_change(): void
    {
        $user = User::create([
            'name' => 'Pelanggan',
            'email' => 'changed@example.test',
            'password' => null,
        ]);
        $user->socialAccounts()->create([
            'provider' => 'google',
            'provider_user_id' => 'linked-google-subject',
        ]);
        $this->configureGoogle();
        $this->mockGoogleUser('linked-google-subject', 'google@example.test', true);

        $this->get('/auth/google/callback?state=state&code=authorization-code')
            ->assertRedirect('http://localhost:3000/auth/callback?error=google_email_unverified');

        $this->assertDatabaseCount('login_events', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_google_code_is_invalidated_after_five_wrong_attempts(): void
    {
        $this->configureGoogle();
        $this->mockGoogleUser('limited-subject', 'limited@example.test', true);

        $response = $this->get('/auth/google/callback?state=state&code=authorization-code');
        $challenge = substr(
            $response->headers->get('Location'),
            strlen('http://localhost:3000/auth/callback#challenge='),
        );
        $user = User::where('email', 'limited@example.test')->firstOrFail();
        $sentCode = $this->sentGoogleCode();
        $wrongCode = $sentCode === '000000' ? '000001' : '000000';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/google/verification/verify', [
                'challenge' => $challenge,
                'code' => $wrongCode,
            ])->assertUnprocessable();
        }

        $this->assertDatabaseCount('google_login_challenges', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('login_events', 0);
    }

    public function test_google_code_resend_is_throttled(): void
    {
        $this->configureGoogle();
        $this->mockGoogleUser('resend-subject', 'resend@example.test', true);

        $response = $this->get('/auth/google/callback?state=state&code=authorization-code');
        $challenge = substr(
            $response->headers->get('Location'),
            strlen('http://localhost:3000/auth/callback#challenge='),
        );

        $this->postJson('/api/google/verification/resend', [
            'challenge' => $challenge,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('challenge');

        Http::assertSentCount(1);
    }

    public function test_google_code_can_be_resent_after_cooldown(): void
    {
        $this->configureGoogle();
        $this->mockGoogleUser('resend-success-subject', 'resend-success@example.test', true);

        $response = $this->get('/auth/google/callback?state=state&code=authorization-code');
        $challenge = substr(
            $response->headers->get('Location'),
            strlen('http://localhost:3000/auth/callback#challenge='),
        );
        $user = User::where('email', 'resend-success@example.test')->firstOrFail();

        $this->travel(61)->seconds();
        $this->postJson('/api/google/verification/resend', [
            'challenge' => $challenge,
        ])->assertOk();
        $this->travelBack();

        Http::assertSentCount(2);
        $this->withHeader('Origin', 'http://localhost:3000')
            ->postJson('/api/google/verification/verify', [
            'challenge' => $challenge,
            'code' => $this->sentGoogleCode(),
        ])->assertOk()->assertJsonMissingPath('token');
    }

    private function configureGoogle(): void
    {
        config([
            'services.frontend_url' => 'http://localhost:3000',
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => 'http://127.0.0.1:8000/auth/google/callback',
            'services.brevo.api_key' => 'test-api-key',
            'mail.from.address' => 'sender@example.test',
            'mail.from.name' => 'Tendaku BWI',
        ]);
        Http::fake([
            'api.brevo.com/v3/smtp/email' => Http::response(['messageId' => 'test-message'], 201),
        ]);
    }

    private function assertSentToBrevo(User $user): void
    {
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://api.brevo.com/v3/smtp/email'
            && $request->hasHeader('api-key', 'test-api-key')
            && $request['sender']['email'] === 'sender@example.test'
            && $request['to'][0]['email'] === $user->email);
    }

    private function sentGoogleCode(): string
    {
        $pair = Http::recorded()->last();
        $content = $pair[0]->data()['textContent'] ?? '';
        $matches = [];

        $this->assertSame(
            1,
            preg_match('/Kode verifikasi login Google Anda: (\d{6})/', $content, $matches),
        );

        return $matches[1];
    }

    private function mockGoogleUser(string $id, string $email, bool $verified): void
    {
        $googleUser = Mockery::mock(GoogleUser::class);
        $googleUser->shouldReceive('getId')->once()->andReturn($id);
        $googleUser->shouldReceive('getEmail')->once()->andReturn($email);
        $googleUser->shouldReceive('getName')->zeroOrMoreTimes()->andReturn('Pengguna Google');
        $googleUser->shouldReceive('getRaw')->once()->andReturn([
            'email_verified' => $verified,
        ]);

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($googleUser);

        Socialite::shouldReceive('driver')
            ->once()
            ->with('google')
            ->andReturn($provider);
    }
}

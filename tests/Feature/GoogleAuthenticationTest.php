<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        config(['services.frontend_url' => 'http://localhost:3000']);

        $this->get('/auth/google/redirect')
            ->assertRedirect('http://localhost:3000/auth/callback?error=google_unconfigured');
    }

    public function test_google_login_creates_customer_and_records_login(): void
    {
        $this->configureGoogle();
        $this->mockGoogleUser('google-subject', 'google@example.test', true);

        $response = $this->get('/auth/google/callback?state=state&code=authorization-code');

        $response->assertRedirect();
        $this->assertStringStartsWith(
            'http://localhost:3000/auth/callback#token=',
            $response->headers->get('Location'),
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
        $this->assertDatabaseHas('login_events', [
            'user_id' => $user->id,
            'provider' => 'google',
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'web',
        ]);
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
    }

    public function test_google_login_rejects_unverified_email(): void
    {
        $this->configureGoogle();
        $this->mockGoogleUser('unverified-subject', 'unverified@example.test', false);

        $this->get('/auth/google/callback?state=state&code=authorization-code')
            ->assertRedirect('http://localhost:3000/auth/callback?error=google_email_unverified');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('login_events', 0);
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

    private function configureGoogle(): void
    {
        config([
            'services.frontend_url' => 'http://localhost:3000',
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => 'http://127.0.0.1:8000/auth/google/callback',
        ]);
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

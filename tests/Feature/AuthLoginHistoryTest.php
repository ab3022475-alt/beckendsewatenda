<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthLoginHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_password_login_records_a_login_event(): void
    {
        $user = User::create([
            'name' => 'Pelanggan Uji',
            'email' => 'pelanggan@example.test',
            'password' => Hash::make('password123'),
        ]);
        $user->markEmailAsVerified();

        $this->withHeader('Origin', 'http://localhost:3000')
            ->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonMissingPath('token')
            ->assertJsonPath('user.id', $user->id);

        $this->assertAuthenticatedAs($user);

        $this->assertDatabaseHas('login_events', [
            'user_id' => $user->id,
            'provider' => 'password',
        ]);
    }

    public function test_failed_password_login_does_not_record_a_login_event(): void
    {
        $user = User::create([
            'name' => 'Pelanggan Uji',
            'email' => 'pelanggan@example.test',
            'password' => Hash::make('password123'),
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('login_events', 0);
    }

    public function test_account_without_a_password_cannot_use_password_login(): void
    {
        $user = User::create([
            'name' => 'Pelanggan Google',
            'email' => 'google@example.test',
            'password' => null,
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'any-password',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('login_events', 0);
    }

    public function test_google_identity_is_linked_to_a_user_separately(): void
    {
        $user = User::create([
            'name' => 'Pelanggan Google',
            'email' => 'google@example.test',
            'password' => null,
        ]);

        $user->socialAccounts()->create([
            'provider' => 'google',
            'provider_user_id' => 'google-subject-123',
        ]);

        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-subject-123',
        ]);
    }

    public function test_registration_sends_a_verification_email_without_authenticating(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        $this->postJson('/api/register', [
            'name' => 'Pelanggan Baru',
            'email' => 'baru@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated()
            ->assertJsonMissingPath('token')
            ->assertJsonPath('email', 'baru@example.test');

        $user = User::where('email', 'baru@example.test')->firstOrFail();
        \Illuminate\Support\Facades\Notification::assertSentTo(
            $user,
            \Illuminate\Auth\Notifications\VerifyEmail::class,
        );
        $this->assertDatabaseCount('login_events', 0);
    }

    public function test_unverified_password_account_cannot_log_in(): void
    {
        $user = User::create([
            'name' => 'Pelanggan Baru',
            'email' => 'belum-verified@example.test',
            'password' => Hash::make('password123'),
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_signed_verification_link_marks_email_verified(): void
    {
        config(['services.frontend_url' => 'http://localhost:3000']);
        $user = User::create([
            'name' => 'Pelanggan Baru',
            'email' => 'baru@example.test',
            'password' => Hash::make('password123'),
        ]);
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())],
        );

        $this->get($url)
            ->assertRedirect('http://localhost:3000/login?verified=1');

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_resend_verification_has_the_same_response_for_unknown_email(): void
    {
        $this->postJson('/api/email/verification-notification', [
            'email' => 'unknown@example.test',
        ])->assertOk()
            ->assertJsonPath(
                'message',
                'Jika email terdaftar dan belum diverifikasi, tautan verifikasi akan dikirim.',
            );
    }

    public function test_changing_email_requires_verification_again(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $user = User::create([
            'name' => 'Pelanggan Uji',
            'email' => 'lama@example.test',
            'password' => Hash::make('password123'),
        ]);
        $user->markEmailAsVerified();

        $this->withToken($user->createToken('web')->plainTextToken)
            ->putJson('/api/user/profile', [
                'name' => 'Pelanggan Uji',
                'email' => 'baru@example.test',
            ])->assertOk();

        $user->refresh();
        $this->assertNull($user->email_verified_at);
        \Illuminate\Support\Facades\Notification::assertSentTo(
            $user,
            \Illuminate\Auth\Notifications\VerifyEmail::class,
        );
        $this->withToken($user->createToken('web')->plainTextToken)
            ->getJson('/api/bookings/my')
            ->assertForbidden();
    }
}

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

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertOk()->assertJsonStructure(['token', 'user']);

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

    public function test_registration_records_the_initial_authenticated_session(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Pelanggan Baru',
            'email' => 'baru@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated();

        $this->assertDatabaseHas('login_events', [
            'provider' => 'password',
        ]);
    }
}

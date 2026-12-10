<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_login_and_access_admin_api(): void
    {
        $admin = User::create([
            'name' => 'Admin Uji',
            'email' => 'admin@example.test',
            'password' => Hash::make('admin-password'),
            'role' => 'admin',
        ]);
        $admin->markEmailAsVerified();

        $response = $this->withHeader('Origin', 'http://localhost:3000')
            ->postJson('/api/login', [
            'email' => $admin->email,
            'password' => 'admin-password',
        ])->assertOk()
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonMissingPath('token');

        $this->getJson('/api/admin/bookings')
            ->assertOk();
    }

    public function test_customer_cannot_access_admin_api(): void
    {
        $customer = User::create([
            'name' => 'Pelanggan Uji',
            'email' => 'customer@example.test',
            'password' => Hash::make('customer-password'),
            'role' => 'customer',
        ]);

        $this->withToken($customer->createToken('web')->plainTextToken)
            ->getJson('/api/admin/bookings')
            ->assertForbidden();
    }

    public function test_logout_revokes_the_access_token(): void
    {
        $user = User::create([
            'name' => 'Admin Uji',
            'email' => 'admin@example.test',
            'password' => Hash::make('admin-password'),
            'role' => 'admin',
        ]);
        $token = $user->createToken('web')->plainTextToken;

        $this->withToken($token)->postJson('/api/logout')
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'web',
        ]);
    }
}

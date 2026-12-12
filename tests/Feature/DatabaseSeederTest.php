<?php

namespace Tests\Feature;

use App\Models\Tent;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_admin_and_tents_with_images(): void
    {
        config(['services.admin.email' => 'tendakubwi@gmail.com']);

        (new DatabaseSeeder)->run();

        $this->assertDatabaseHas('users', [
            'email' => 'tendakubwi@gmail.com',
            'role' => 'admin',
        ]);
        $this->assertDatabaseHas('tents', [
            'name' => 'Tenda Dome 2 Orang',
            'image_url' => 'https://webbebinum-frontend.vercel.app/stitch/tent-dome.jpg',
        ]);
        $this->assertDatabaseCount('tents', 3);
    }

    public function test_rerunning_it_preserves_existing_account_and_inventory_values(): void
    {
        config(['services.admin.email' => 'tendakubwi@gmail.com']);

        $user = User::create([
            'name' => 'Akun Pemilik',
            'email' => 'tendakubwi@gmail.com',
            'password' => Hash::make('existing-password'),
            'role' => 'customer',
        ]);
        $tent = Tent::create([
            'name' => 'Tenda Dome 2 Orang',
            'capacity' => 2,
            'price_per_day' => 75000,
            'stock_total' => 8,
            'stock_available' => 2,
            'status' => 'booked',
        ]);

        (new DatabaseSeeder)->run();
        (new DatabaseSeeder)->run();

        $this->assertSame('admin', $user->fresh()->role);
        $this->assertSame('Akun Pemilik', $user->fresh()->name);
        $this->assertTrue(Hash::check('existing-password', $user->fresh()->password));
        $this->assertSame(2, $tent->fresh()->stock_available);
        $this->assertSame('booked', $tent->fresh()->status);
        $this->assertNotEmpty($tent->fresh()->image_url);
        $this->assertDatabaseCount('tents', 3);
    }

    public function test_it_requires_a_valid_admin_email(): void
    {
        config(['services.admin.email' => '']);

        $this->expectException(\InvalidArgumentException::class);
        (new DatabaseSeeder)->run();
    }
}

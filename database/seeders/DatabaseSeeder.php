<?php

namespace Database\Seeders;

use App\Models\Tent;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $admin = User::updateOrCreate(
            ['email' => 'admin@camping.test'],
            [
                'name' => 'Admin BWI Camping',
                'password' => Hash::make('password'),
                'role' => 'admin',
            ]
        );
        if (! $admin->hasVerifiedEmail()) {
            $admin->markEmailAsVerified();
        }

        $tents = [
            ['name' => 'Tenda Dome 2 Orang', 'capacity' => 2, 'price_per_day' => 75000, 'stock_total' => 8, 'stock_available' => 8],
            ['name' => 'Tenda Dome 4 Orang', 'capacity' => 4, 'price_per_day' => 125000, 'stock_total' => 6, 'stock_available' => 6],
            ['name' => 'Tenda Keluarga 6 Orang', 'capacity' => 6, 'price_per_day' => 180000, 'stock_total' => 4, 'stock_available' => 4],
        ];

        foreach ($tents as $tent) {
            Tent::updateOrCreate(
                ['name' => $tent['name']],
                [...$tent, 'status' => 'available']
            );
        }
    }
}

<?php

namespace Database\Seeders;

use App\Models\Tent;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $adminEmail = trim((string) config('services.admin.email'));
        if (! filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Set ADMIN_EMAIL to a valid admin email before seeding.');
        }

        $admin = User::firstOrCreate(
            ['email' => $adminEmail],
            [
                'name' => 'Admin Tendaku BWI',
                'password' => Hash::make(Str::random(64)),
                'role' => 'admin',
            ],
        );
        if ($admin->role !== 'admin') {
            $admin->forceFill(['role' => 'admin'])->save();
        }

        $tents = [
            [
                'name' => 'Tenda Dome 2 Orang',
                'capacity' => 2,
                'price_per_day' => 75000,
                'stock_total' => 8,
                'stock_available' => 8,
                'image_url' => 'https://webbebinum-frontend.vercel.app/stitch/tent-dome.jpg',
            ],
            [
                'name' => 'Tenda Dome 4 Orang',
                'capacity' => 4,
                'price_per_day' => 125000,
                'stock_total' => 6,
                'stock_available' => 6,
                'image_url' => 'https://webbebinum-frontend.vercel.app/stitch/catalog-tent-family.jpg',
            ],
            [
                'name' => 'Tenda Keluarga 6 Orang',
                'capacity' => 6,
                'price_per_day' => 180000,
                'stock_total' => 4,
                'stock_available' => 4,
                'image_url' => 'https://webbebinum-frontend.vercel.app/stitch/catalog-tent-glamping.jpg',
            ],
        ];

        foreach ($tents as $tent) {
            $record = Tent::firstOrCreate(
                ['name' => $tent['name']],
                [...$tent, 'status' => 'available'],
            );

            if (! $record->image_url) {
                $record->forceFill(['image_url' => $tent['image_url']])->save();
            }
        }
    }
}

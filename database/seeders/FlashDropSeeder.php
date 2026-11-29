<?php

namespace Database\Seeders;

use App\Models\Drop;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class FlashDropSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => Hash::make('password'),
            ]
        );

        $now = now();

        $drops = [
            [
                'sku' => 'FLASH-ACTIVE-001',
                'title' => 'Active Flash Drop',
                'price_cents' => 1999,
                'total_stock' => 100,
                'available_stock' => 100,
                'starts_at' => $now->copy()->subHour(),
                'ends_at' => $now->copy()->addDay(),
            ],
            [
                'sku' => 'FLASH-UPCOMING-001',
                'title' => 'Upcoming Flash Drop',
                'price_cents' => 2999,
                'total_stock' => 50,
                'available_stock' => 50,
                'starts_at' => $now->copy()->addDay(),
                'ends_at' => $now->copy()->addDays(2),
            ],
            [
                'sku' => 'FLASH-EXPIRED-001',
                'title' => 'Expired Flash Drop',
                'price_cents' => 999,
                'total_stock' => 25,
                'available_stock' => 25,
                'starts_at' => $now->copy()->subDays(2),
                'ends_at' => $now->copy()->subDay(),
            ],
        ];

        foreach ($drops as $drop) {
            Drop::firstOrCreate(
                ['sku' => $drop['sku']],
                $drop
            );
        }
    }
}

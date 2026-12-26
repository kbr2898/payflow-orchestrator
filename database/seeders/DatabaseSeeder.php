<?php

namespace Database\Seeders;

use App\Models\Merchant;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Merchant::updateOrCreate(
            ['code' => 'MERCH-DEMO-01'],
            [
                'name' => 'Demo Commerce Store',
                'email' => 'merchant@example.com',
                'api_key' => 'pf_live_demo_merchant_key',
                'is_active' => true,
            ]
        );
    }
}

<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Demo login used by the Postman collection: demo / password
        User::factory()->create([
            'name' => 'Demo User',
            'username' => 'demo',
            'phone' => '9000000001',
            'email' => 'demo@courtbook.test',
        ]);

        User::factory()->count(10)->create();
    }
}

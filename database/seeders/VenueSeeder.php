<?php

namespace Database\Seeders;

use App\Models\Court;
use App\Models\Venue;
use Illuminate\Database\Seeder;

class VenueSeeder extends Seeder
{
    public function run(): void
    {
        $venues = [
            ['name' => 'Smash Point Arena',      'city' => 'Bengaluru', 'open_time' => '06:00', 'close_time' => '22:00', 'courts' => 4],
            ['name' => 'Shuttle Hub Koramangala', 'city' => 'Bengaluru', 'open_time' => '05:30', 'close_time' => '23:00', 'courts' => 3],
            ['name' => 'Feather Court Andheri',  'city' => 'Mumbai',    'open_time' => '06:00', 'close_time' => '22:00', 'courts' => 3],
            ['name' => 'Rally Zone Powai',       'city' => 'Mumbai',    'open_time' => '07:00', 'close_time' => '21:00', 'courts' => 2],
            ['name' => 'Drop Shot Club',         'city' => 'Pune',      'open_time' => '06:00', 'close_time' => '22:00', 'courts' => 2],
            ['name' => 'Net Play Gachibowli',    'city' => 'Hyderabad', 'open_time' => '06:00', 'close_time' => '22:00', 'courts' => 2],
            ['name' => 'Baseline Badminton',     'city' => 'Chennai',   'open_time' => '06:00', 'close_time' => '20:00', 'courts' => 2],
            ['name' => 'Ace Courts Noida',       'city' => 'Noida',     'open_time' => '06:00', 'close_time' => '22:00', 'courts' => 2],
            ['name' => 'Closed For Renovation',  'city' => 'Delhi',     'open_time' => '06:00', 'close_time' => '22:00', 'courts' => 1, 'is_active' => false],
        ];

        foreach ($venues as $data) {
            $venue = Venue::create([
                'name' => $data['name'],
                'city' => $data['city'],
                'address' => $data['city'].' Sports Complex',
                'open_time' => $data['open_time'].':00',
                'close_time' => $data['close_time'].':00',
                'timezone' => 'Asia/Kolkata',
                'is_active' => $data['is_active'] ?? true,
            ]);

            for ($i = 1; $i <= $data['courts']; $i++) {
                Court::create(['venue_id' => $venue->id, 'name' => "Court {$i}"]);
            }
        }
    }
}

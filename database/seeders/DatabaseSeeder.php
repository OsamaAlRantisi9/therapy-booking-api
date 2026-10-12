<?php

namespace Database\Seeders;

use App\Models\AvailabilitySlot;
use App\Models\Client;
use App\Models\Therapist;
use Illuminate\Database\Seeder;

/** Demo data for local development (made-up people). */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Client::factory()->count(3)->create();

        Therapist::factory()->count(3)->create()->each(function (Therapist $therapist) {
            // Three 50-minute sessions a day for the next five days.
            foreach (range(1, 5) as $day) {
                foreach ([10, 13, 16] as $hour) {
                    $start = now()->addDays($day)->setTime($hour, 0);
                    AvailabilitySlot::create([
                        'therapist_id' => $therapist->id,
                        'starts_at' => $start,
                        'ends_at' => $start->copy()->addMinutes(50),
                    ]);
                }
            }
        });
    }
}

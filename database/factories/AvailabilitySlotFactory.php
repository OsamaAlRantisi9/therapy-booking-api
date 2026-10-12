<?php

namespace Database\Factories;

use App\Models\AvailabilitySlot;
use App\Models\Therapist;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AvailabilitySlot> */
class AvailabilitySlotFactory extends Factory
{
    public function definition(): array
    {
        $start = now()->addDays(3)->setTime(10, 0);

        return [
            'therapist_id' => Therapist::factory(),
            'starts_at' => $start,
            'ends_at' => $start->copy()->addMinutes(50),
            'is_booked' => false,
        ];
    }

    public function startingIn(string $modifier): static
    {
        return $this->state(function () use ($modifier) {
            $start = now()->modify($modifier);

            return ['starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(50)];
        });
    }
}

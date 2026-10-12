<?php

namespace Database\Factories;

use App\Models\Therapist;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Therapist> */
class TherapistFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'specialty' => fake()->randomElement(['Anxiety', 'Depression', 'Couples therapy', 'CBT']),
            'rate_minor' => 25000, // 25.000 JOD (the dinar has 3 decimal places)
            'currency' => 'JOD',
        ];
    }
}

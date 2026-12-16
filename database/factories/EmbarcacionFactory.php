<?php

namespace Database\Factories;

use App\Models\Embarcacion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Embarcacion>
 */
class EmbarcacionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'matricula' => fake()->unique()->numerify('LEB-####'),
            'nombre' => fake()->randomElement(['Don', 'San', 'Doña', 'Mi']).' '.fake()->firstName(),
            'senal_llamada' => fake()->bothify('CA####'),
        ];
    }
}

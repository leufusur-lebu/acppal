<?php

namespace Database\Factories;

use App\Enums\Rol;
use App\Models\Embarcacion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Embarcacion>
 */
class EmbarcacionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => fake()->randomElement(['Don', 'San', 'Doña', 'Mi']).' '.fake()->firstName(),
            'senal_llamada' => fake()->bothify('CA####'),
            'matricula' => fake()->unique()->numerify('LEB-####'),
            'armador_id' => User::factory()->state(['rol' => Rol::Armador]),
        ];
    }
}

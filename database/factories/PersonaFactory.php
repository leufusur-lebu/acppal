<?php

namespace Database\Factories;

use App\Models\Persona;
use App\Support\Rut;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Persona>
 */
class PersonaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'rut' => Rut::desdeNumero(fake()->unique()->numberBetween(5_000_000, 25_000_000)),
            'nombre' => fake()->name(),
            'telefono' => fake()->numerify('+569########'),
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\Proveedor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Proveedor>
 */
class ProveedorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'razon_social' => fake()->company(),
            'rut' => fake()->unique()->numerify('7#.###.###-#'),
            'telefono' => fake()->numerify('+569########'),
            'sec_numero' => fake()->numerify('SEC-#####'),
            'sec_vence' => now()->addYear()->toDateString(),
        ];
    }

    public function secVencida(): static
    {
        return $this->state(['sec_vence' => now()->subDay()->toDateString()]);
    }
}

<?php

namespace Database\Factories;

use App\Models\Proveedor;
use App\Models\Vehiculo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehiculo>
 */
class VehiculoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'proveedor_id' => Proveedor::factory(),
            'patente' => strtoupper(fake()->unique()->bothify('????##')),
            'aprobado_at' => now(),
        ];
    }

    public function pendiente(): static
    {
        return $this->state(['aprobado_at' => null]);
    }
}

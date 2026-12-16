<?php

namespace Database\Factories;

use App\Enums\EstadoSolicitud;
use App\Enums\Rol;
use App\Models\Embarcacion;
use App\Models\Persona;
use App\Models\Proveedor;
use App\Models\Solicitud;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Solicitud>
 */
class SolicitudFactory extends Factory
{
    public function definition(): array
    {
        $inicio = now()->addDays(2)->setTime(9, 0);

        return [
            'embarcacion_id' => Embarcacion::factory(),
            'persona_id' => Persona::factory(),
            'calidad_solicitante' => Rol::Armador,
            'proveedor_id' => Proveedor::factory(),
            'sitio' => 'Muelle principal',
            'posicion_abarloada' => 1,
            'cantidad_litros' => 3000,
            'tipo_combustible' => 'Diésel',
            'inicio_programado' => $inicio,
            'termino_programado' => $inicio->copy()->addHours(2),
            'vigilancia_especial' => false,
            'responsable_vigilancia' => fake()->name(),
            'declaracion_seguridad_aceptada_at' => now(),
        ];
    }

    /** El solicitante queda vinculado a la matrícula con la calidad indicada. */
    public function configure(): static
    {
        return $this->afterCreating(function (Solicitud $solicitud) {
            $solicitud->persona->vincular($solicitud->embarcacion, $solicitud->calidad_solicitante);
        });
    }

    public function enEstado(EstadoSolicitud $estado): static
    {
        return $this->state(['estado' => $estado]);
    }
}

<?php

namespace Database\Factories;

use App\Enums\EstadoVehiculo;
use App\Enums\TipoDocumento;
use App\Models\Proveedor;
use App\Models\Vehiculo;
use App\Models\VehiculoDocumento;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;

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
            'estado' => EstadoVehiculo::Pendiente,
        ];
    }

    public function aprobado(): static
    {
        return $this->state(['estado' => EstadoVehiculo::Aprobado, 'revisado_at' => now()]);
    }

    /** Con sus tres documentos, que vencen en la fecha indicada (por defecto, en un año). */
    public function conDocumentos(?string $vence = null): static
    {
        return $this->afterCreating(function (Vehiculo $vehiculo) use ($vence) {
            foreach (TipoDocumento::cases() as $tipo) {
                $ruta = "{$vehiculo->id}/{$tipo->value}.pdf";
                Storage::disk(VehiculoDocumento::DISCO)->put($ruta, "%PDF-1.4\n% Documento de demostración\n");
                $vehiculo->documentos()->create([
                    'tipo' => $tipo,
                    'numero' => $tipo === TipoDocumento::Sec ? 'SEC-00001' : null,
                    'vence' => $vence ?? now()->addYear()->toDateString(),
                    'ruta' => $ruta,
                ]);
            }
        });
    }
}

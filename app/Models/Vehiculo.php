<?php

namespace App\Models;

use App\Exceptions\PatenteNoDisponible;
use Database\Factories\VehiculoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Vehículo de un proveedor. El proveedor ingresa la patente y queda pendiente; una vez aprobada
 * por la Administración, con ella y el RUT de la empresa se entra sin cuenta.
 */
#[Fillable(['proveedor_id', 'patente', 'contacto'])]
class Vehiculo extends Model
{
    /** @use HasFactory<VehiculoFactory> */
    use HasFactory;

    public const MENSAJE_FORMATO = 'La patente no es válida. Escríbela sin el dígito verificador, por ejemplo BBCL23 o AB1234.';

    protected function casts(): array
    {
        return [
            'aprobado_at' => 'datetime',
        ];
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /** @param  Builder<Vehiculo>  $query */
    public function scopeAprobados(Builder $query): void
    {
        $query->whereNotNull('aprobado_at');
    }

    /** @param  Builder<Vehiculo>  $query */
    public function scopePendientes(Builder $query): void
    {
        $query->whereNull('aprobado_at');
    }

    public function estaAprobado(): bool
    {
        return $this->aprobado_at !== null;
    }

    /**
     * Habilita la patente para ingresar. Una patente aprobada pertenece a un solo proveedor.
     *
     * @throws PatenteNoDisponible
     */
    public function aprobar(User $administrador): void
    {
        DB::transaction(function () use ($administrador) {
            $otro = static::query()->aprobados()->with('proveedor')
                ->where('patente', $this->patente)
                ->where('proveedor_id', '!=', $this->proveedor_id)
                ->lockForUpdate()
                ->first();

            if ($otro) {
                throw new PatenteNoDisponible("La patente {$this->patente} ya está aprobada para {$otro->proveedor->razon_social}.");
            }

            $this->forceFill(['aprobado_at' => $this->aprobado_at ?? now(), 'aprobado_por_id' => $this->aprobado_por_id ?? $administrador->id])->save();
        });
    }

    /**
     * Patente en mayúsculas y sin separadores (BBCL23, AB1234). Devuelve null si no tiene
     * formato de placa chilena, por ejemplo si incluye el dígito verificador.
     */
    public static function normalizarPatente(?string $valor): ?string
    {
        $patente = strtoupper(preg_replace('/[\s.\-·]/u', '', (string) $valor));

        return preg_match('/^(?=.{5,6}$)[A-Z]{2,4}\d{2,4}$/', $patente) ? $patente : null;
    }
}

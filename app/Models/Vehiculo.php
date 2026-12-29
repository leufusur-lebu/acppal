<?php

namespace App\Models;

use App\Enums\EstadoVehiculo;
use App\Enums\TipoDocumento;
use App\Exceptions\VehiculoNoAprobable;
use Database\Factories\VehiculoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Camión de un proveedor, con su documentación. Lo ingresa el proveedor y lo aprueba la Administración.
 */
#[Fillable(['patente'])]
class Vehiculo extends Model
{
    /** @use HasFactory<VehiculoFactory> */
    use HasFactory;

    protected $attributes = [
        'estado' => 'pendiente',
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoVehiculo::class,
            'revisado_at' => 'datetime',
        ];
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(VehiculoDocumento::class);
    }

    public function documento(TipoDocumento $tipo): ?VehiculoDocumento
    {
        return $this->documentos->firstWhere('tipo', $tipo);
    }

    /** @param  Builder<Vehiculo>  $query */
    public function scopeEnEstado(Builder $query, EstadoVehiculo $estado): void
    {
        $query->where('estado', $estado);
    }

    /** Al ingresar o cambiar documentos, la Administración debe revisar de nuevo. */
    public function dejarPendiente(): void
    {
        $this->forceFill([
            'estado' => EstadoVehiculo::Pendiente,
            'motivo_rechazo' => null,
            'revisado_at' => null,
            'revisado_por_id' => null,
        ])->save();
    }

    /**
     * Aprueba el vehículo si tiene todos sus documentos vigentes. La autorización SEC revisada
     * pasa a la empresa, que es donde se exige para autorizar una faena.
     *
     * @throws VehiculoNoAprobable
     */
    public function aprobar(User $revisor): void
    {
        DB::transaction(function () use ($revisor) {
            $this->load('documentos', 'proveedor');

            foreach (TipoDocumento::cases() as $tipo) {
                if (! $this->documento($tipo)?->estaVigente()) {
                    throw new VehiculoNoAprobable("{$this->patente}: falta o está vencido el documento {$tipo->etiqueta()}.");
                }
            }

            $otro = static::query()->enEstado(EstadoVehiculo::Aprobado)->with('proveedor')
                ->where('patente', $this->patente)
                ->whereKeyNot($this->id)
                ->first();

            if ($otro) {
                throw new VehiculoNoAprobable("La patente {$this->patente} ya está aprobada para {$otro->proveedor->razon_social}.");
            }

            $this->forceFill([
                'estado' => EstadoVehiculo::Aprobado,
                'motivo_rechazo' => null,
                'revisado_at' => now(),
                'revisado_por_id' => $revisor->id,
            ])->save();

            $sec = $this->documento(TipoDocumento::Sec);

            if ($this->proveedor->sec_vence === null || $sec->vence->gt($this->proveedor->sec_vence)) {
                $this->proveedor->update(['sec_numero' => $sec->numero, 'sec_vence' => $sec->vence]);
            }
        });
    }

    public function rechazar(User $revisor, string $motivo): void
    {
        $this->forceFill([
            'estado' => EstadoVehiculo::Rechazado,
            'motivo_rechazo' => $motivo,
            'revisado_at' => now(),
            'revisado_por_id' => $revisor->id,
        ])->save();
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

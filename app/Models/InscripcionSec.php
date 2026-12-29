<?php

namespace App\Models;

use App\Enums\EstadoVehiculo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Inscripción SEC de la empresa como transportista, enviada por el proveedor.
 * Al aprobarla, la Administración la deja como la autorización SEC vigente de la empresa.
 */
#[Fillable(['numero', 'vence', 'ruta'])]
class InscripcionSec extends Model
{
    protected $table = 'inscripciones_sec';

    protected $attributes = [
        'estado' => 'pendiente',
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoVehiculo::class,
            'vence' => 'date',
            'revisado_at' => 'datetime',
        ];
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /** @param  Builder<InscripcionSec>  $query */
    public function scopeEnEstado(Builder $query, EstadoVehiculo $estado): void
    {
        $query->where('estado', $estado);
    }

    public function aprobar(User $revisor): void
    {
        DB::transaction(function () use ($revisor) {
            $this->revisar(EstadoVehiculo::Aprobado, $revisor);
            $this->proveedor->update([
                'sec_numero' => $this->numero,
                'sec_vence' => $this->vence,
                'sec_sin_vencimiento' => $this->vence === null,
            ]);
        });
    }

    public function rechazar(User $revisor, string $motivo): void
    {
        $this->revisar(EstadoVehiculo::Rechazado, $revisor, $motivo);
    }

    private function revisar(EstadoVehiculo $estado, User $revisor, ?string $motivo = null): void
    {
        $this->forceFill([
            'estado' => $estado,
            'motivo_rechazo' => $motivo,
            'revisado_at' => now(),
            'revisado_por_id' => $revisor->id,
        ])->save();
    }
}

<?php

namespace App\Models;

use App\Enums\TipoDocumento;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tipo', 'numero', 'vence', 'ruta'])]
class VehiculoDocumento extends Model
{
    /** Disco privado: los archivos solo se entregan por VehiculoController::documento. */
    public const DISCO = 'documentos';

    protected function casts(): array
    {
        return [
            'tipo' => TipoDocumento::class,
            'vence' => 'date',
        ];
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class);
    }

    public function estaVigente(): bool
    {
        // Sin fecha = declarado sin vencimiento (solo se permite en la inscripción SEC)
        return $this->vence === null || $this->vence->endOfDay()->isFuture();
    }
}

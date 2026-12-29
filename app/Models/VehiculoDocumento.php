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

    /** Por ejemplo: "BBCL23, Revisión técnica (vence 15-10-2027)". */
    public function descripcion(): string
    {
        return "{$this->vehiculo->patente}, {$this->tipo->etiqueta()} (vence {$this->vence->format('d-m-Y')})";
    }

    public function estaVigente(): bool
    {
        return $this->vence->endOfDay()->isFuture();
    }
}

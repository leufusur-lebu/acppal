<?php

namespace App\Models;

use App\Enums\EstadoSolicitud;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['solicitud_id', 'user_id', 'persona_id', 'patente', 'estado_anterior', 'estado_nuevo', 'motivo'])]
class SolicitudHistorial extends Model
{
    protected $table = 'solicitud_historial';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'estado_anterior' => EstadoSolicitud::class,
            'estado_nuevo' => EstadoSolicitud::class,
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /** Nombre de quien hizo el cambio. */
    public function autor(): string
    {
        return $this->usuario?->name
            ?? $this->persona?->nombre
            ?? ($this->patente ? "Proveedor, patente {$this->patente}" : 'Sistema');
    }
}

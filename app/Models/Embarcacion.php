<?php

namespace App\Models;

use Database\Factories\EmbarcacionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nombre', 'senal_llamada', 'matricula', 'armador_id'])]
class Embarcacion extends Model
{
    /** @use HasFactory<EmbarcacionFactory> */
    use HasFactory;

    protected $table = 'embarcaciones';

    public function armador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'armador_id');
    }

    public function capitanes(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'capitan_embarcacion');
    }

    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class);
    }
}

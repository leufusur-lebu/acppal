<?php

namespace App\Models;

use Database\Factories\EmbarcacionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['matricula', 'nombre', 'senal_llamada'])]
class Embarcacion extends Model
{
    /** @use HasFactory<EmbarcacionFactory> */
    use HasFactory;

    protected $table = 'embarcaciones';

    /** Armadores y capitanes vinculados por RUT, con su calidad en el pivote. */
    public function personas(): BelongsToMany
    {
        return $this->belongsToMany(Persona::class)->withPivot('calidad')->withTimestamps();
    }

    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class);
    }

    /** Matrícula en mayúsculas y sin espacios sobrantes, para que el control por matrícula no duplique. */
    public static function normalizarMatricula(string $matricula): string
    {
        return mb_strtoupper(preg_replace('/\s+/', ' ', trim($matricula)));
    }
}

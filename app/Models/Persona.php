<?php

namespace App\Models;

use App\Enums\Rol;
use Database\Factories\PersonaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Armador o capitán que solicita desde el portal público, sin cuenta: se identifica por RUT.
 */
#[Fillable(['rut', 'nombre', 'telefono', 'email'])]
class Persona extends Model
{
    /** @use HasFactory<PersonaFactory> */
    use HasFactory;

    public function embarcaciones(): BelongsToMany
    {
        return $this->belongsToMany(Embarcacion::class)->withPivot('calidad')->withTimestamps()->orderBy('matricula');
    }

    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class);
    }

    /** Calidad (armador o capitán) con que está vinculada a la embarcación, o null si no lo está. */
    public function calidadEn(Embarcacion|int $embarcacion): ?Rol
    {
        $id = $embarcacion instanceof Embarcacion ? $embarcacion->id : $embarcacion;
        $calidad = $this->embarcaciones()->whereKey($id)->first()?->pivot->calidad;

        return $calidad ? Rol::from($calidad) : null;
    }

    /** Vincula (o actualiza la calidad de) esta persona con una embarcación. */
    public function vincular(Embarcacion $embarcacion, Rol $calidad): void
    {
        $this->embarcaciones()->syncWithoutDetaching([$embarcacion->id => ['calidad' => $calidad->value]]);
    }
}

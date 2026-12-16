<?php

namespace App\Models;

use App\Enums\Rol;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'rol', 'rut', 'telefono', 'proveedor_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'rol' => Rol::class,
        ];
    }

    public function tieneRol(Rol ...$roles): bool
    {
        return in_array($this->rol, $roles, true);
    }

    /** Embarcaciones de las que es armador. */
    public function embarcacionesComoArmador(): HasMany
    {
        return $this->hasMany(Embarcacion::class, 'armador_id');
    }

    /** Embarcaciones en las que está asignado como capitán o patrón. */
    public function embarcacionesComoCapitan(): BelongsToMany
    {
        return $this->belongsToMany(Embarcacion::class, 'capitan_embarcacion');
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /**
     * Embarcaciones para las que este usuario puede crear solicitudes.
     *
     * @return Builder<Embarcacion>
     */
    public function embarcacionesDisponibles(): Builder
    {
        return match ($this->rol) {
            Rol::Armador => Embarcacion::query()->where('armador_id', $this->id),
            Rol::Capitan => Embarcacion::query()->whereHas('capitanes', fn ($q) => $q->whereKey($this->id)),
            default => Embarcacion::query()->whereRaw('1 = 0'),
        };
    }
}

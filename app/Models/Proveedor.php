<?php

namespace App\Models;

use Database\Factories\ProveedorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable(['razon_social', 'rut', 'telefono', 'representante_rut', 'representante_nombres', 'representante_apellidos', 'sec_numero', 'sec_vence'])]
class Proveedor extends Model
{
    /** @use HasFactory<ProveedorFactory> */
    use HasFactory;

    protected $table = 'proveedores';

    protected function casts(): array
    {
        return [
            'sec_vence' => 'date',
            'autorregistrado' => 'boolean',
        ];
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function vehiculos(): HasMany
    {
        return $this->hasMany(Vehiculo::class)->orderBy('patente');
    }

    /**
     * Empresas que se pueden elegir en una solicitud. Las que se registran solas aparecen
     * cuando la Administración ya les revisó una autorización SEC.
     *
     * @param  Builder<Proveedor>  $query
     */
    public function scopeElegibles(Builder $query): void
    {
        $query->where(fn ($q) => $q->where('autorregistrado', false)->orWhereNotNull('sec_vence'));
    }

    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class);
    }

    /** Autorización SEC vigente en la fecha indicada (resolución 12.600, A.2). */
    public function secVigenteAl(Carbon $fecha): bool
    {
        return $this->sec_vence !== null && $this->sec_vence->endOfDay()->gte($fecha);
    }
}

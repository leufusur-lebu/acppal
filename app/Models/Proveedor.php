<?php

namespace App\Models;

use Database\Factories\ProveedorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable(['razon_social', 'rut', 'telefono', 'sec_numero', 'sec_vence'])]
class Proveedor extends Model
{
    /** @use HasFactory<ProveedorFactory> */
    use HasFactory;

    protected $table = 'proveedores';

    protected function casts(): array
    {
        return [
            'sec_vence' => 'date',
        ];
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Vehículos de la empresa, aprobados y pendientes (ver Vehiculo). */
    public function vehiculos(): HasMany
    {
        return $this->hasMany(Vehiculo::class)->orderBy('patente');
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

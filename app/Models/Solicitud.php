<?php

namespace App\Models;

use App\Enums\EstadoSolicitud;
use App\Enums\Rol;
use App\Exceptions\TransicionNoPermitida;
use Database\Factories\SolicitudFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Solicitud de autorización para faena de combustible (Anexo A, resolución C.P. LEB. Ord. 12.600).
 */
#[Fillable([
    'embarcacion_id',
    'persona_id',
    'calidad_solicitante',
    'proveedor_id',
    'sitio',
    'posicion_abarloada',
    'cantidad_litros',
    'tipo_combustible',
    'inicio_programado',
    'termino_programado',
    'faena_simultanea',
    'vigilancia_especial',
    'vigilancia_motivo',
    'rancho_a_la_gira',
    'responsable_vigilancia',
    'declaracion_seguridad_aceptada_at',
])]
class Solicitud extends Model
{
    /** @use HasFactory<SolicitudFactory> */
    use HasFactory;

    protected $table = 'solicitudes';

    /** Punto 8 de la resolución: máximo hasta la tercera embarcación abarloada. */
    public const POSICION_MAXIMA = 3;

    public const TIPOS_COMBUSTIBLE = ['Diésel', 'Gasolina'];

    /** Estados en que la faena ocupa el muelle (para detectar faenas en el mismo horario). */
    public const ESTADOS_ACTIVOS = [EstadoSolicitud::Autorizada, EstadoSolicitud::EnFaena, EstadoSolicitud::Suspendida];

    protected $attributes = [
        'estado' => 'borrador',
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoSolicitud::class,
            'calidad_solicitante' => Rol::class,
            'inicio_programado' => 'datetime',
            'termino_programado' => 'datetime',
            'vigilancia_especial' => 'boolean',
            'declaracion_seguridad_aceptada_at' => 'datetime',
            'autorizada_at' => 'datetime',
            'comex_at' => 'datetime',
            'finex_at' => 'datetime',
            'terminada_at' => 'datetime',
            'enviada_at' => 'datetime',
        ];
    }

    public function embarcacion(): BelongsTo
    {
        return $this->belongsTo(Embarcacion::class);
    }

    /** Armador o capitán que solicitó. */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /** Camión que el proveedor enviará; vehiculo_patente conserva la patente si luego se elimina. */
    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class);
    }

    public function autorizadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autorizada_por_id');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(SolicitudHistorial::class)->latest('id');
    }

    /**
     * Solicitudes que un usuario con cuenta puede ver según su rol.
     *
     * @param  Builder<Solicitud>  $query
     */
    public function scopeVisiblesPara(Builder $query, User $usuario): void
    {
        match ($usuario->rol) {
            Rol::Capitania, Rol::Administracion => $query->where('estado', '!=', EstadoSolicitud::Borrador),
            Rol::Proveedor => $query
                ->where('proveedor_id', $usuario->proveedor_id ?? 0)
                ->whereIn('estado', [EstadoSolicitud::Autorizada, EstadoSolicitud::EnFaena, EstadoSolicitud::Suspendida, EstadoSolicitud::Terminada]),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * Solicitudes de las matrículas vinculadas a una persona (el control se lleva por matrícula).
     *
     * @param  Builder<Solicitud>  $query
     */
    public function scopeDeMatriculasDe(Builder $query, Persona $persona): void
    {
        $query->whereIn('embarcacion_id', $persona->embarcaciones()->select('embarcaciones.id'));
    }

    public function esVisiblePara(User|Persona $actor): bool
    {
        return $actor instanceof Persona
            ? $this->rolDe($actor) !== null
            : static::query()->visiblesPara($actor)->whereKey($this->id)->exists();
    }

    /**
     * Rol con que el actor interviene en esta solicitud: el de su cuenta, o la calidad
     * (armador o capitán) con que su RUT está vinculado a la matrícula. Null si no tiene vínculo.
     */
    public function rolDe(User|Persona $actor): ?Rol
    {
        if ($actor instanceof Persona) {
            return $actor->calidadEn($this->embarcacion_id);
        }

        return match ($actor->rol) {
            Rol::Capitania, Rol::Administracion => $actor->rol,
            Rol::Proveedor => $actor->proveedor_id !== null && $this->proveedor_id === $actor->proveedor_id ? Rol::Proveedor : null,
            default => null,
        };
    }

    public function esEditablePor(User|Persona $actor): bool
    {
        return in_array($this->estado, [EstadoSolicitud::Borrador, EstadoSolicitud::Observada], true)
            && $this->rolDe($actor)?->esSolicitante() === true;
    }

    /**
     * Estados a los que el actor puede llevar esta solicitud.
     *
     * @return list<EstadoSolicitud>
     */
    public function accionesDisponiblesPara(User|Persona $actor): array
    {
        $rol = $this->rolDe($actor);

        if ($rol === null) {
            return [];
        }

        return collect($this->estado->transiciones())
            ->filter(fn (array $roles) => in_array($rol, $roles, true))
            ->keys()
            ->map(fn (string $valor) => EstadoSolicitud::from($valor))
            ->values()
            ->all();
    }

    /**
     * Cambia el estado validando rol, vínculo, motivo y reglas de la resolución.
     * Deja registro en el historial.
     *
     * @param  array{folio_capitania?: ?string, inspeccion_polmar?: ?string, aviso_canal?: ?string}  $datos
     *
     * @throws TransicionNoPermitida
     */
    public function cambiarEstado(EstadoSolicitud $destino, User|Persona $actor, ?string $motivo = null, array $datos = []): void
    {
        if (! $this->estado->puedePasarA($destino, $this->rolDe($actor))) {
            throw new TransicionNoPermitida(
                "No puedes pasar la solicitud de {$this->estado->etiqueta()} a {$destino->etiqueta()}."
            );
        }

        $motivo = filled($motivo) ? trim($motivo) : null;

        if (EstadoSolicitud::exigeMotivo($destino) && $motivo === null) {
            throw new TransicionNoPermitida('Debes indicar el motivo.');
        }

        $this->validarReglasPara($destino);

        DB::transaction(function () use ($destino, $actor, $motivo, $datos) {
            $anterior = $this->estado;

            match ($destino) {
                EstadoSolicitud::Enviada => $this->enviada_at = now(),
                EstadoSolicitud::Autorizada => $this->forceFill([
                    'autorizada_por_id' => $actor->id,
                    'autorizada_at' => now(),
                    'folio_capitania' => $datos['folio_capitania'] ?? null,
                    'inspeccion_polmar' => $datos['inspeccion_polmar'] ?? null,
                ]),
                EstadoSolicitud::EnFaena => $this->forceFill([
                    'comex_at' => $this->comex_at ?? now(),
                    // Al reanudar una faena suspendida se mantiene el aviso original
                    'aviso_canal' => $this->comex_at ? $this->aviso_canal : ($datos['aviso_canal'] ?? null),
                ]),
                EstadoSolicitud::Terminada => $this->terminada_at = now(),
                default => null,
            };

            $this->estado = $destino;
            $this->save();

            $this->historial()->create([
                'user_id' => $actor instanceof User ? $actor->id : null,
                'persona_id' => $actor instanceof Persona ? $actor->id : null,
                'estado_anterior' => $anterior,
                'estado_nuevo' => $destino,
                'motivo' => $motivo,
            ]);
        });
    }

    /**
     * El capitán o armador registra el aviso de término (FINEX). No cambia el estado:
     * la faena la cierra el proveedor al marcarla terminada.
     */
    public function registrarFinex(Persona $persona, ?string $canal = null): void
    {
        if ($this->rolDe($persona) === null
            || ! in_array($this->estado, [EstadoSolicitud::EnFaena, EstadoSolicitud::Terminada], true)) {
            throw new TransicionNoPermitida('Solo puedes registrar FINEX en una faena iniciada.');
        }

        if ($this->finex_at !== null) {
            throw new TransicionNoPermitida('El FINEX ya fue registrado.');
        }

        $this->forceFill(['finex_at' => now(), 'aviso_canal' => $canal ?? $this->aviso_canal])->save();
    }

    /**
     * Otras faenas autorizadas o en curso cuyo horario se cruza con esta.
     * Como el puerto aún no define sitios, la Capitanía decide con esta información (punto 8).
     *
     * @return Collection<int, Solicitud>
     */
    public function faenasEnMismoHorario(): Collection
    {
        return static::query()
            ->with('embarcacion')
            ->whereKeyNot($this->id)
            ->whereIn('estado', self::ESTADOS_ACTIVOS)
            ->where('inicio_programado', '<', $this->termino_programado)
            ->where('termino_programado', '>', $this->inicio_programado)
            ->orderBy('inicio_programado')
            ->get();
    }

    /**
     * Camiones del proveedor que se pueden enviar: aprobados y con sus documentos vigentes al terminar la faena.
     *
     * @return HasMany<Vehiculo, Proveedor>
     */
    public function vehiculosDisponibles(): HasMany
    {
        return $this->proveedor->vehiculos()->alDiaAl($this->termino_programado->max(now()));
    }

    /** El proveedor elige el camión después de la autorización y antes de que comience la faena. */
    public function puedeElegirVehiculo(User|Persona $actor): bool
    {
        return $this->estado === EstadoSolicitud::Autorizada && $this->rolDe($actor) === Rol::Proveedor;
    }

    /** @throws TransicionNoPermitida */
    public function asignarVehiculo(int $vehiculoId, User $actor): void
    {
        if (! $this->puedeElegirVehiculo($actor)) {
            throw new TransicionNoPermitida('Solo el proveedor puede elegir el camión, antes de que comience la faena.');
        }

        $vehiculo = $this->vehiculosDisponibles()->whereKey($vehiculoId)->first()
            ?? throw new TransicionNoPermitida('Ese camión no está aprobado con sus documentos al día para la fecha de la faena.');

        $this->forceFill(['vehiculo_id' => $vehiculo->id, 'vehiculo_patente' => $vehiculo->patente])->save();
    }

    /** @throws TransicionNoPermitida */
    private function validarReglasPara(EstadoSolicitud $destino): void
    {
        if ($destino === EstadoSolicitud::Enviada) {
            if ($this->declaracion_seguridad_aceptada_at === null) {
                throw new TransicionNoPermitida('Falta aceptar la declaración de medidas de seguridad.');
            }

            if (blank($this->responsable_vigilancia)) {
                throw new TransicionNoPermitida('Falta designar al responsable de vigilancia.');
            }

            if ($this->posicion_abarloada < 1 || $this->posicion_abarloada > self::POSICION_MAXIMA) {
                throw new TransicionNoPermitida('La faena solo se permite hasta la 3.ª embarcación abarloada.');
            }

            if ($this->termino_programado->lte($this->inicio_programado)) {
                throw new TransicionNoPermitida('El término programado debe ser posterior al inicio.');
            }
        }

        if ($destino === EstadoSolicitud::Autorizada && $impedimentos = $this->proveedor->impedimentosAl($this->termino_programado)) {
            throw new TransicionNoPermitida(implode(' ', $impedimentos));
        }

        // Al comenzar (o terminar sin COMEX), el camión elegido debe seguir aprobado y al día
        if ($this->estado === EstadoSolicitud::Autorizada
            && in_array($destino, [EstadoSolicitud::EnFaena, EstadoSolicitud::Terminada], true)) {
            if ($this->vehiculo_id === null) {
                throw new TransicionNoPermitida('El proveedor aún no indica qué camión enviará.');
            }

            if (! $this->vehiculosDisponibles()->whereKey($this->vehiculo_id)->exists()) {
                throw new TransicionNoPermitida("El camión {$this->vehiculo_patente} ya no está aprobado con sus documentos al día. El proveedor debe elegir otro.");
            }
        }
    }
}

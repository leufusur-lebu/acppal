<?php

namespace App\Enums;

/**
 * Estados de una solicitud de faena de combustible.
 *
 * Camino principal: Borrador → Enviada → Autorizada → En faena → Terminada.
 * Excepciones: Observada, Rechazada, Suspendida y Cancelada.
 */
enum EstadoSolicitud: string
{
    case Borrador = 'borrador';
    case Enviada = 'enviada';
    case Observada = 'observada';
    case Rechazada = 'rechazada';
    case Autorizada = 'autorizada';
    case EnFaena = 'en_faena';
    case Suspendida = 'suspendida';
    case Terminada = 'terminada';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Enviada => 'Enviada',
            self::Observada => 'Observada',
            self::Rechazada => 'Rechazada',
            self::Autorizada => 'Autorizada',
            self::EnFaena => 'En faena',
            self::Suspendida => 'Suspendida',
            self::Terminada => 'Terminada',
            self::Cancelada => 'Cancelada',
        };
    }

    /** El proveedor ve una faena autorizada como "Pendiente". */
    public function etiquetaPara(?Rol $rol): string
    {
        if ($rol === Rol::Proveedor && $this === self::Autorizada) {
            return 'Pendiente';
        }

        return $this->etiqueta();
    }

    public function color(): string
    {
        return match ($this) {
            self::Borrador, self::Cancelada => 'gray',
            self::Enviada => 'blue',
            self::Observada, self::Suspendida => 'yellow',
            self::Rechazada => 'red',
            self::Autorizada, self::EnFaena => 'indigo',
            self::Terminada => 'green',
        };
    }

    public function esFinal(): bool
    {
        return in_array($this, [self::Rechazada, self::Terminada, self::Cancelada], true);
    }

    /**
     * Transiciones permitidas: estado destino => roles que pueden hacerla.
     *
     * @return array<string, list<Rol>>
     */
    public function transiciones(): array
    {
        $solicitantes = [Rol::Armador, Rol::Capitan];

        return match ($this) {
            self::Borrador => [
                self::Enviada->value => $solicitantes,
                self::Cancelada->value => $solicitantes,
            ],
            self::Enviada => [
                self::Autorizada->value => [Rol::Capitania],
                self::Observada->value => [Rol::Capitania],
                self::Rechazada->value => [Rol::Capitania],
                self::Cancelada->value => $solicitantes,
            ],
            self::Observada => [
                self::Enviada->value => $solicitantes,
                self::Cancelada->value => $solicitantes,
            ],
            self::Autorizada => [
                self::EnFaena->value => [Rol::Capitan, Rol::Armador],
                self::Terminada->value => [Rol::Proveedor],
                self::Cancelada->value => $solicitantes,
            ],
            self::EnFaena => [
                self::Terminada->value => [Rol::Proveedor],
                self::Suspendida->value => [Rol::Administracion],
            ],
            self::Suspendida => [
                self::EnFaena->value => [Rol::Administracion],
                self::Cancelada->value => [Rol::Administracion],
            ],
            self::Rechazada, self::Terminada, self::Cancelada => [],
        };
    }

    public function puedePasarA(self $destino, ?Rol $rol): bool
    {
        $roles = $this->transiciones()[$destino->value] ?? null;

        return $roles !== null && $rol !== null && in_array($rol, $roles, true);
    }

    /** Transiciones que exigen dejar un motivo. */
    public static function exigeMotivo(self $destino): bool
    {
        return in_array($destino, [self::Observada, self::Rechazada, self::Suspendida, self::Cancelada], true);
    }

    /** Texto del botón que lleva a este estado. */
    public function accion(): string
    {
        return match ($this) {
            self::Enviada => 'Enviar a Capitanía',
            self::Autorizada => 'Autorizar',
            self::Observada => 'Observar',
            self::Rechazada => 'Rechazar',
            self::EnFaena => 'Iniciar faena (COMEX)',
            self::Suspendida => 'Suspender',
            self::Terminada => 'Marcar terminada',
            self::Cancelada => 'Cancelar',
            default => $this->etiqueta(),
        };
    }
}

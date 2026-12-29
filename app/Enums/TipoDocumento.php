<?php

namespace App\Enums;

/** Documentos del camión abastecedor que verifica la Administración (resolución 12.600, A.2). */
enum TipoDocumento: string
{
    case Sec = 'sec';
    case RevisionTecnica = 'revision_tecnica';
    case Extintores = 'extintores';

    /** La inscripción SEC puede no indicar fecha de vencimiento. */
    public function puedeNoVencer(): bool
    {
        return $this === self::Sec;
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Sec => 'Inscripción SEC del camión tanque',
            self::RevisionTecnica => 'Revisión técnica',
            self::Extintores => 'Certificado de extintores',
        };
    }
}

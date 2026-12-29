<?php

namespace App\Enums;

/** Documentos del camión abastecedor que verifica la Administración (resolución 12.600, A.2). */
enum TipoDocumento: string
{
    case Sec = 'sec';
    case RevisionTecnica = 'revision_tecnica';
    case Extintores = 'extintores';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Sec => 'Autorización SEC de transporte de combustibles',
            self::RevisionTecnica => 'Revisión técnica',
            self::Extintores => 'Certificado de extintores',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Enums;

/** Why RH sends a document back: the person reads it, in «usted», and hands in another. */
enum RejectionReason: string
{
    case Illegible = 'illegible';
    case Expired = 'expired';
    case Wrong = 'wrong';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Illegible => 'No se lee',
            self::Expired => 'Está vencido',
            self::Wrong => 'No es el documento que se pide',
            self::Other => 'Otro motivo',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Data;

/** One thing that waits for a person in the inbox of Pendientes: what it is, whose, since when, and where it is resolved. */
final readonly class PendingItem
{
    public function __construct(
        /** 'vacations'|'expenses'|'attendance'|'onboarding'|'recruitment'|'complaints'|'telework'|'screenings'|'channels'|'signups' */
        public string $tool,
        /** «Solicitud de 5 días (15 al 19 dic)» */
        public string $title,
        /** «Mariana López» or «Folio Q-0142» */
        public ?string $subject,
        /** «Planta Apodaca» */
        public ?string $detail,
        /** Y-m-d */
        public string $since,
        /** Y-m-d */
        public ?string $dueOn,
        /** The relative path where it is resolved. */
        public string $href,
        /** «Revisar», «Aprobar», «Acusar recibo» */
        public string $action,
    ) {}
}

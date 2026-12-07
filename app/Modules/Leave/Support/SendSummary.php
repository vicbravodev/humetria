<?php

declare(strict_types=1);

namespace App\Modules\Leave\Support;

use App\Modules\Leave\Data\StatementSendOutcome;

/** What RH reads after «Enviar constancia»: one sentence for each thing that happened. */
final class SendSummary
{
    public static function of(StatementSendOutcome $sent): string
    {
        $said = array_filter([
            $sent->notified === 0 ? null : 'Se avisó a '.($sent->notified === 1 ? '1 persona que su constancia está lista.' : "{$sent->notified} personas que su constancia está lista."),
            $sent->invited === 0 ? null : ($sent->invited === 1 ? 'Se envió 1 enlace para crear su acceso, porque aún no lo tiene.' : "Se enviaron {$sent->invited} enlaces para crear su acceso, porque aún no lo tienen."),
            $sent->covered === 0 ? null : "{$sent->covered} ya ".($sent->covered === 1 ? 'tiene' : 'tienen').' acceso y nada por confirmar.',
            $sent->unreached === 0 ? null : "{$sent->unreached} sin correo: no se ".($sent->unreached === 1 ? 'le' : 'les').' envió nada.',
        ]);

        return $said === [] ? 'No se envió nada.' : implode(' ', $said);
    }
}

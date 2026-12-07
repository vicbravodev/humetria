<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

/** What kind of document an acta is, as the public page names it (spec §7): never its title, which may name someone. */
final class DocumentKinds
{
    private const array LABELS = [
        'disclosure.policy' => 'Acuse de política',
        'telework.document' => 'Acuse de documento de teletrabajo',
        'telework.equipment' => 'Respuesta sobre equipo',
        'telework.visit' => 'Autorización de visita',
        'telework.certificate' => 'Constancia «la norma no aplica»',
        'seating.risks' => 'Acuse de riesgos (Ley Silla)',
        'seating.assessment' => 'Evaluación de riesgo (Ley Silla)',
        'seating.certificate' => 'Constancia «la norma no aplica»',
        'leave.statement' => 'Constancia anual de vacaciones',
        'onboarding.contract' => 'Acuse del contrato',
        'attendance.agreement' => 'Acuerdo de registro de jornada',
        'attendance.week' => 'Confirmación u objeción de semana',
    ];

    public static function label(string $kind): string
    {
        return self::LABELS[$kind] ?? 'Documento firmado';
    }
}

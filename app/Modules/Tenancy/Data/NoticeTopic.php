<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Data;

/**
 * What a notice is about: the company can turn a topic off on WhatsApp (it goes by mail only), and the person can mute the
 * ones that are not mandatory. Survey invitations are the company's alone: NOM-035 has deadlines.
 */
enum NoticeTopic: string
{
    case Attendance = 'attendance';
    case Leave = 'leave';
    case Expenses = 'expenses';
    case Approvals = 'approvals';
    case Documents = 'documents';
    case SurveyResults = 'survey_results';
    case Wellbeing = 'wellbeing';
    case Onboarding = 'onboarding';
    case Recruitment = 'recruitment';
    case SurveyInvitations = 'survey_invitations';

    public function label(): string
    {
        return match ($this) {
            self::Attendance => 'Asistencia',
            self::Leave => 'Vacaciones',
            self::Expenses => 'Gastos',
            self::Approvals => 'Le toca aprobar',
            self::Documents => 'Documentos y políticas',
            self::SurveyResults => 'Encuestas (resultados)',
            self::Wellbeing => 'Bienestar',
            self::Onboarding => 'Nuevo ingreso',
            self::Recruitment => 'Reclutamiento (candidatos)',
            self::SurveyInvitations => 'Invitaciones a encuestas',
        };
    }

    /** Whether the person may turn the topic off for themselves; the rest carry a legal deadline or a decision. */
    public function personMayMute(): bool
    {
        return in_array($this, [self::Attendance, self::Leave, self::Expenses, self::SurveyResults], true);
    }
}

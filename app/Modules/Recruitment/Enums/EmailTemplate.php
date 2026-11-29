<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** The emails a company writes to its candidates, each with its own text (recruitment_settings.email_templates). */
enum EmailTemplate: string
{
    case Received = 'received';
    case StageChanged = 'stage_changed';
    case Interview = 'interview';
    case Rejected = 'rejected';
    case Offer = 'offer';
    case TalentPoolRenewal = 'talent_pool_renewal';
    case DataRequestAnswered = 'data_request_answered';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Postulación recibida',
            self::StageChanged => 'Cambio de etapa',
            self::Interview => 'Invitación a entrevista',
            self::Rejected => 'Rechazo',
            self::Offer => 'Oferta',
            self::TalentPoolRenewal => 'Renovación de la bolsa de talento',
            self::DataRequestAnswered => 'Respuesta a una solicitud de datos',
        };
    }
}

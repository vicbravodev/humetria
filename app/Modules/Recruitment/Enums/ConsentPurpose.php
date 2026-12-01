<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** What a candidate agreed to, each with the version of the privacy notice it was given under. */
enum ConsentPurpose: string
{
    case Process = 'process';
    case TalentPool = 'talent_pool';
    case AiAssessmentNotice = 'ai_assessment_notice';
    /** The notices of their application by WhatsApp, to the mobile they wrote: only theirs to give, never RH's. */
    case WhatsApp = 'whatsapp';
}

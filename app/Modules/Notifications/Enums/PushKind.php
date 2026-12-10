<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Enums;

/**
 * The only thing a push says: which of these things happened. It travels encrypted to the phone, and the app (not the server)
 * decides the text shown for each (`noticeOf` in `resources/js/lib/pwa/sw-rules.ts`). A new kind needs its text there, its line in
 * the privacy notice and its test. The values are the words the app reads; never a free text, a name, a time or a decision.
 */
enum PushKind: string
{
    /** RH reviewed a mark made without connection (verified, or incorrect with its correction). */
    case MarkReviewed = 'mark_reviewed';

    /** RH answered a request to correct, approving or rejecting it. */
    case CorrectionResolved = 'correction_resolved';

    /** RH reviewed the person's overtime and some day was left not authorized. Never which day nor the decision. */
    case OvertimeReviewed = 'overtime_reviewed';

    /** A survey's link went out to the person (its first invitation or a reminder). Never which survey. */
    case SurveyPending = 'survey_pending';

    /**
     * The title the installed app shows, the same as the web app's (`noticeOf` in `resources/js/lib/pwa/sw-rules.ts`): Apple and
     * Google need it in the notice itself, and it is the kind's fixed text, never anything of the person.
     */
    public function title(): string
    {
        return $this === self::SurveyPending ? 'Encuestas' : 'Registro de jornada';
    }

    /** The text under the title, fixed by the kind as in the web app's. */
    public function body(): string
    {
        return match ($this) {
            self::MarkReviewed => 'Recursos Humanos revisó una de sus marcas',
            self::CorrectionResolved => 'Respondieron su solicitud de corrección',
            self::OvertimeReviewed => 'Recursos Humanos revisó sus horas extra',
            self::SurveyPending => 'Tiene una encuesta pendiente',
        };
    }
}

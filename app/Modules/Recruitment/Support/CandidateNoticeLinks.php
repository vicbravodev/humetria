<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Messaging\Contracts\InvitationLinks;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Messaging\Data\WhatsAppInvitation;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CareersStatusCode;
use App\Modules\Recruitment\Models\SentCandidateNotice;

/**
 * What the WhatsApp job needs to send a notice to a candidate, read when it runs: the mobile, the template and its words, and
 * the company's code for the button (`m/{code}`). Null when the notice is gone, or the candidate took the consent back, was
 * blocked or lost their mobile while it waited: the message then closes uncharged (Review Focus 5).
 */
final readonly class CandidateNoticeLinks implements InvitationLinks
{
    public function type(): string
    {
        return InvitationReference::CANDIDATE_NOTICE;
    }

    public function whatsApp(string $invitationId): ?WhatsAppInvitation
    {
        $notice = SentCandidateNotice::query()->find($invitationId);
        $candidate = $notice === null ? null : Candidate::query()->find($notice->candidate_id);

        if ($notice === null || $candidate?->mobile === null || ! $candidate->reachableByWhatsApp()) {
            return null;
        }

        return new WhatsAppInvitation($candidate->mobile, $notice->template, $notice->parameters, CareersStatusCode::for());
    }
}

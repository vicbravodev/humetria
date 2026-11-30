<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Messaging\Contracts\InvitationLinks;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Messaging\Data\WhatsAppInvitation;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Tenancy\Contracts\Companies;

/**
 * What the WhatsApp job needs to send an invitation's link, read when it runs (the queue never carries it): the company and the
 * last day, never the survey, the application nor a field. One instance per mode, since each mode has its own invitation type
 * and template. Null when the invitation no longer waits: answered, cancelled, of the other mode, the application closed or
 * past its last day, the company may not send, or the person left the roster or has no mobile.
 */
final readonly class SurveyInvitationLinks implements InvitationLinks
{
    public function __construct(private SurveyMode $mode, private Roster $roster, private Companies $companies, private SendingStop $stop) {}

    public function type(): string
    {
        return $this->mode === SurveyMode::Identified ? InvitationReference::SURVEY_INVITATION_IDENTIFIED : InvitationReference::SURVEY_INVITATION_ANONYMOUS;
    }

    public function whatsApp(string $invitationId): ?WhatsAppInvitation
    {
        $invitation = Invitation::query()->with('application')->find($invitationId);
        $application = $invitation?->application;

        if ($invitation === null || $application === null || $invitation->answered || $invitation->cancelled
            || $application->status !== ApplicationStatus::Open || SurveyClock::hasClosed($application->closes_on) || $this->stop->reason() !== null
            || Survey::query()->whereKey($application->survey_id)->value('mode') !== $this->mode) {
            return null;
        }

        $person = $this->roster->find($invitation->employee_id);

        if ($person === null || ! $person->active || $person->mobile === null) {
            return null;
        }

        return new WhatsAppInvitation(
            $person->mobile,
            // Kept in step with TemplateRegistry::forInvitation() by its test.
            $this->mode === SurveyMode::Identified ? 'custom_survey_invite_identified_v1' : 'custom_survey_invite_anonymous_v1',
            [$this->companies->current()->tradeName, $application->closes_on->isoFormat('D [de] MMMM')],
            $invitation->surveyToken(),
        );
    }
}

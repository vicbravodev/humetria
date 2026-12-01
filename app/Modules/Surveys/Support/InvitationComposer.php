<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Surveys\Enums\SurveyMessage;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Notifications\SurveyInvitation;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use LogicException;

/**
 * Builds the notification that carries a person's link: the one place that knows what an invitation is made of. What is the
 * same for everyone in the company is read once per instance.
 */
final class InvitationComposer
{
    private ?CompanySummary $company = null;

    private ?string $contact = null;

    private ?string $home = null;

    public function __construct(private readonly Companies $companies, private readonly WorkerLinks $links) {}

    public function compose(Invitation $invitation, Application $application, Survey $survey, RosterEntry $person, string $token, SurveyMessage $message): SurveyInvitation
    {
        $this->company ??= $this->companies->current();
        $this->contact ??= $this->companies->contact();
        $this->home ??= $this->links->home();

        return new SurveyInvitation($message !== SurveyMessage::Invitation, $token, $person->name, $this->company, $this->contact, $application->closes_on, $survey->mode, $application->min_group ?? throw new LogicException("Application [{$application->id}] has not launched."), $this->home, self::reference($invitation, $application, $survey->mode, $message));
    }

    /**
     * Which invitation a message carries, for Messaging to follow it: each mode has its own type, as it has its own template; a
     * reminder and the news of a later last day name theirs.
     */
    private static function reference(Invitation $invitation, Application $application, SurveyMode $mode, SurveyMessage $message): InvitationReference
    {
        $type = $mode === SurveyMode::Identified ? InvitationReference::SURVEY_INVITATION_IDENTIFIED : InvitationReference::SURVEY_INVITATION_ANONYMOUS;

        return new InvitationReference($type, $invitation->id, InvitationReference::SURVEY_APPLICATION, $application->id, $message->template($mode));
    }
}

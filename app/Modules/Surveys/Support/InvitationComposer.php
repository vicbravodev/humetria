<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Surveys\Models\Application;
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

    public function compose(Application $application, Survey $survey, RosterEntry $person, string $token, bool $reminder): SurveyInvitation
    {
        $this->company ??= $this->companies->current();
        $this->contact ??= $this->companies->contact();
        $this->home ??= $this->links->home();

        return new SurveyInvitation($reminder, $token, $person->name, $this->company, $this->contact, $application->closes_on, $survey->mode, $application->min_group ?? throw new LogicException("Application [{$application->id}] has not launched."), $this->home);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A send of an application's links went out to these people (a first invitation or a reminder that really left). Dispatched
 * once committed. Ids only: never the survey, its name, its questions nor how it is answered.
 */
final readonly class SurveyInvitationsSent implements ShouldDispatchAfterCommit
{
    /**
     * @param  list<string>  $employeeIds
     */
    public function __construct(public string $tenantId, public string $applicationId, public array $employeeIds) {}
}

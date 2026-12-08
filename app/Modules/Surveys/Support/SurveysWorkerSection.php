<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;

/**
 * «Encuestas pendientes» in the person's start, while they have an invitation with its link sent to an open application they
 * have not answered: it leads to the first one's personal link, the one of their message (derived from its current version,
 * never rotated here, so the message keeps working). It names no survey and tells nothing but how many wait.
 */
final readonly class SurveysWorkerSection implements WorkerSection
{
    public function __construct(private SendingStop $stop) {}

    public function for(WorkerIdentity $person): ?WorkerSectionLink
    {
        $open = Invitation::query()
            ->where('employee_id', $person->employeeId)
            ->whereNotNull('token_hash')
            ->where('answered', false)
            ->where('cancelled', false)
            ->whereHas('application', fn ($application) => $application->where('status', ApplicationStatus::Open))
            ->with('application')
            ->orderBy('invited_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (Invitation $invitation): bool => $invitation->application !== null && ! SurveyClock::hasClosed($invitation->application->closes_on))
            ->values();

        $first = $open->first();

        // The company is asked only when something waits: most people have no survey pending.
        if ($first === null || $this->stop->reason() !== null) {
            return null;
        }

        return new WorkerSectionLink('custom_surveys', 'Encuestas pendientes', 'Contéstelas antes de que cierren', route('surveys.respond.show', $first->surveyToken()), $open->count(), external: true);
    }
}

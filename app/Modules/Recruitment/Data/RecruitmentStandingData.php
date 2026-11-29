<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Data;

/**
 * `openVacancies` are the vacancies taking applications; `applicationsByStage` the active applications of those vacancies,
 * by the type of their stage (every StageType value, at zero when empty); `pendingRequisitions` the requisitions waiting for
 * approval; `offersAwaitingAnswer` the offers sent and not answered; `dataRequestsDueSoon` the ARCO requests still owed (R28: open, or
 * answered without the answer reaching the person) with 5
 * days or less to their due date in the company's zone, the overdue ones included; `interviewsUpcoming` the interviews
 * still to come of applications in the process; `scorecardsPending` the scorecards not sent yet of their interviews that
 * already started, one per interviewer; `offersPendingApproval` the offers that wait for someone with «Aprobar ofertas»;
 * `hiresThisMonth` the applications hired since the first of the month in the company's zone; `timeToFillDays` the median
 * days to fill of the offers accepted in the last 12 months (Métricas), null without any; `candidatesErasedThisMonth` the
 * blocked candidates the retention erases before the month ends in the company's zone (the overdue ones included);
 * `vacanciesWithoutRange` the vacancies not closed (draft, open or paused) without their whole salary range (minimum, maximum
 * and unit: R4 does not publish them), and `vacancyWithoutRangeId` the one of them created first, null without any;
 * `applicationsAwaitingReview` the active applications of open vacancies still in a stage of type `applied` (nobody has
 * moved them: «por revisar» in the list of vacancies) more than 5 days after they came in.
 */
final readonly class RecruitmentStandingData
{
    /**
     * @param  array<string, int>  $applicationsByStage
     */
    public function __construct(
        public int $openVacancies,
        public array $applicationsByStage,
        public int $pendingRequisitions,
        public int $offersAwaitingAnswer,
        public int $dataRequestsDueSoon,
        public int $interviewsUpcoming,
        public int $scorecardsPending,
        public int $offersPendingApproval = 0,
        public int $hiresThisMonth = 0,
        public ?float $timeToFillDays = null,
        public int $candidatesErasedThisMonth = 0,
        public int $vacanciesWithoutRange = 0,
        public ?string $vacancyWithoutRangeId = null,
        public int $applicationsAwaitingReview = 0,
    ) {}
}

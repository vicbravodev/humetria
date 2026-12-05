<?php

declare(strict_types=1);

namespace App\Modules\Telework\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Telework\Enums\EquipmentStatus;
use App\Modules\Telework\Enums\NoticeKind;
use App\Modules\Telework\Enums\RowState;
use App\Modules\Telework\Enums\TeleworkerStatus;
use App\Modules\Telework\Enums\TrainingStanding;
use App\Modules\Telework\Models\Checklist;
use App\Modules\Telework\Models\ChecklistAnswer;
use App\Modules\Telework\Models\ChecklistApplication;
use App\Modules\Telework\Models\ChecklistPhoto;
use App\Modules\Telework\Models\ChecklistQuestion;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Telework\Models\EquipmentItem;
use App\Modules\Telework\Models\SafetyCommittee;
use App\Modules\Telework\Models\TeleworkDocument;
use App\Modules\Telework\Models\Teleworker;
use App\Modules\Telework\Models\Training;
use App\Modules\Telework\Models\WorkerNotice;
use App\Modules\Telework\Models\Workplace;
use App\Modules\Telework\Models\WorkplaceReview;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\MemberSummary;
use App\Modules\Tenancy\Data\WorkCenterProfile;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use LogicException;

/**
 * What the printable dossier («expediente») of a work center sends to the browser (criterio C-30): one block of evidence
 * per row of table 10.3, complete and in a fixed number of queries whatever the people and documents. The dossier may
 * leave the system on paper, so it carries dates, states, names and counts, and never the checklist answers, the risk
 * notes, the special needs, the photos, the notices' descriptions, the review notes, the refusal reasons or any IP: the
 * photos and the answers are only counted, with a link back into the application.
 *
 * Marital status, phone and home address (5.1) are for whoever manages NOM-037; the Comisión reads the rest (C-18).
 *
 * ponytail: the whole dossier is built and held in memory (complete lists, printed by the browser). Past about 5k people
 * in one center, generate it as a queued PDF instead.
 */
final readonly class Dossier
{
    private const int TRAINING_MONTHS = 12;

    /** What a row says to the person on screen (the whole detail or a part of it), worded on paper without addressing anyone. */
    private const array PAPER = [
        'llévalos por separado.' => 'se llevan por separado.',
        'Aún no subes la Política de Teletrabajo.' => 'Aún no se sube la Política de Teletrabajo.',
        'Aún no subes la información sobre los riesgos del Teletrabajo.' => 'Aún no se sube la información sobre los riesgos del Teletrabajo.',
        'Aún no subes este documento.' => 'Aún no se sube este documento.',
        'Registra la Comisión de seguridad e higiene del centro.' => 'Falta registrar la Comisión de seguridad e higiene del centro.',
    ];

    /** The gender as the 5.1 list words it; the Roster says it as female, male or other. */
    private const array GENDERS = ['female' => 'Mujer', 'male' => 'Hombre', 'other' => 'Otro'];

    public function __construct(
        private ComplianceRows $rows,
        private WorkCenters $workCenters,
        private Roster $roster,
        private WorkplaceStanding $standing,
        private Settings $settings,
        private Coverage $coverage,
        private AckProgress $acknowledgements,
        private TrainingDue $training,
        private Members $members,
        private DossierSignatures $signatures,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(mixed $tenant, WorkCenterProfile $profile, string $generatedBy, bool $personal, bool $readyOnly = false, bool $onPaper = false): array
    {
        $now = CarbonImmutable::now();
        $people = Teleworker::query()->where('work_center_id', $profile->id)->where('status', TeleworkerStatus::Active)->orderBy('created_at')->orderBy('id')->get();
        // Every array_values() of this class with an ignore re-lists what a fresh get() already gives as a list, or feeds a
        // whereIn or a lookup keyed by id: the keys are never read.
        $names = $this->roster->findMany(array_values($people->map(fn (Teleworker $person): string => $person->employee_id)->all())); // @pest-mutate-ignore: UnwrapArrayValues
        // The foreign key guarantees the employee of every period.
        $nameOf = fn (Teleworker $person): string => $names[$person->employee_id]->name;
        $evidence = $this->evidence($tenant, $profile->id);
        [$documents, $given] = $this->documents($tenant, $profile->id);
        [$equipment, $answered] = $this->equipment($people, $nameOf);

        return [
            'workCenterId' => $profile->id,
            'header' => [
                'legalName' => $profile->legalName,
                'rfc' => $profile->rfc,
                'workCenter' => $profile->name,
                'address' => $profile->address,
                'generatedOn' => $this->day($now),
                'generatedBy' => $generatedBy,
            ],
            'rows' => array_map(fn (ComplianceRow $row): array => [
                'numeral' => $row->numeral,
                'label' => $row->label,
                'state' => $row->state->value,
                'stateLabel' => $row->state->label(),
                'detail' => $onPaper && $row->detail !== null ? strtr($row->detail, self::PAPER) : $row->detail,
            ], array_values(array_filter($this->rows->for($profile->id), fn (ComplianceRow $row): bool => ! $readyOnly || $row->state === RowState::Done))),
            'roster' => $this->roster($people, $names, $personal),
            'workplaces' => $this->workplaces($people, $nameOf),
            'checklist' => $this->checklist($profile->id),
            'documents' => $documents,
            'equipment' => $equipment,
            'trainings' => $this->trainings($profile->id, $now),
            'overdue' => $this->overdue($people, $nameOf, $now),
            'notices' => $this->notices($profile->id),
            'committee' => $this->committee($tenant, $profile->id),
            'evidence' => $evidence,
            'signatures' => $this->signatures->of($given, $answered),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Teleworker>  $people
     * @param  array<string, \App\Modules\Organization\Data\RosterEntry>  $names
     * @return list<array<string, mixed>>
     */
    private function roster($people, array $names, bool $personal): array
    {
        $states = $this->workCenters->states();

        return array_values($people->map(function (Teleworker $person) use ($names, $personal, $states): array { // @pest-mutate-ignore: UnwrapArrayValues
            $entry = $names[$person->employee_id];

            return [
                'name' => $entry->name,
                // 5.1 b), d) and e): what the roster asks of each person besides the title of the job.
                'gender' => self::GENDERS[$entry->gender] ?? $entry->gender,
                'jobTitle' => $entry->jobTitle,
                'jobProfile' => $person->job_profile,
                'activities' => $person->activities,
                'percentage' => $person->telework_percentage,
                'startedOn' => $person->started_at === null ? null : $this->day($person->started_at),
                ...($personal ? [
                    // The database requires the estado civil of an active person: the ?-> only narrows the type.
                    'maritalStatus' => $person->marital_status?->value, // @pest-mutate-ignore: RemoveNullSafeOperator
                    'contactPhone' => $person->contact_phone,
                    'homeAddress' => $person->homeAddress($states),
                ] : []),
            ];
        })->all());
    }

    /**
     * The workplaces in use of the active people with the latest decision of the Comisión: its date, decision, method and the
     * note the Comisión wrote, which grounds the decision before an inspector (R2-compliance-13). Whoever reads the dossier
     * (owner, RH, the Comisión of the center) already reads that note on the review (`ReviewDetail`). Never its action plan,
     * nor the answers, their notes or photos.
     *
     * @param  \Illuminate\Support\Collection<int, Teleworker>  $people
     * @param  Closure(Teleworker): string  $nameOf
     * @return list<array<string, mixed>>
     */
    private function workplaces($people, Closure $nameOf): array
    {
        $byId = $people->keyBy('id');
        $places = Workplace::query()->whereNull('retired_at')->whereIn('teleworker_id', array_values($byId->keys()->all()))->orderBy('created_at')->orderBy('id')->get(); // @pest-mutate-ignore: UnwrapArrayValues
        $reviews = $this->standing->latestReviews(array_values($places->map(fn (Workplace $place): string => $place->id)->all())); // @pest-mutate-ignore: UnwrapArrayValues
        $months = $this->settings->periodMonths();
        $unfavorable = $this->unfavorable(array_values(array_filter(array_map(fn (WorkplaceReview $review): ?string => $review->application_id, $reviews))));

        return array_values($places->map(function (Workplace $place) use ($byId, $nameOf, $reviews, $months, $unfavorable): array { // @pest-mutate-ignore: UnwrapArrayValues
            $review = $reviews[$place->id] ?? null;
            $status = $this->standing->statusOf($review, fn (): int => $months);
            $person = $byId->get($place->teleworker_id) ?? throw new LogicException("Workplace [{$place->id}] has no active person.");

            return [
                'person' => $nameOf($person),
                'status' => $status->value,
                'statusLabel' => $status->label(),
                'review' => $review === null ? null : [
                    'decidedOn' => $this->day($review->decided_at),
                    'decision' => $review->decision->label(),
                    'method' => $review->method->label(),
                    'validUntil' => $review->decision->validates() ? $this->day($this->standing->expiryAfter($review, $months)->subDay()) : null,
                    'unfavorable' => $review->application_id === null ? null : $unfavorable[$review->application_id] ?? 0,
                    'note' => $review->notes,
                ],
            ];
        })->all());
    }

    /**
     * How many answers of each submitted checklist were the unfavorable one: a count, never which answers nor their notes.
     *
     * @param  list<string>  $applicationIds
     * @return array<string, int> by application id
     */
    private function unfavorable(array $applicationIds): array
    {
        if ($applicationIds === []) {
            return [];
        }

        $answers = ChecklistAnswer::query()->whereIn('application_id', $applicationIds)->get(['application_id', 'question_id', 'answer']);
        $questions = ChecklistQuestion::query()->whereIn('id', $answers->pluck('question_id'))->get(['id', 'favorable'])->keyBy('id');
        $counts = [];

        foreach ($answers as $answer) {
            $question = $questions->get($answer->question_id);
            $given = $answer->answer;
            $counts[$answer->application_id] = ($counts[$answer->application_id] ?? 0) + ($question !== null && $given !== null && AnswerRules::unfavorable($question->favorable, $given) ? 1 : 0);
        }

        return $counts;
    }

    /**
     * The published checklist and the requirements of 5.1.1 and chapter 7 it leaves without a question.
     *
     * @return array<string, mixed>|null
     */
    private function checklist(string $workCenterId): ?array
    {
        $checklist = Checklist::latestPublished($workCenterId);

        if ($checklist === null) {
            return null;
        }

        $gaps = [];

        foreach ($this->coverage->missing($checklist) as $section => $requirements) {
            if ($requirements !== []) {
                $gaps[] = ['section' => $section, 'requirements' => array_map(fn ($requirement): string => $requirement->label(), $requirements)];
            }
        }

        return [
            'version' => $checklist->version,
            'publishedOn' => $checklist->published_at === null ? null : $this->day($checklist->published_at),
            'gaps' => $gaps,
        ];
    }

    /**
     * The version in force of each document with the incisos it covers and, for the ones people confirm, how many did; and
     * those confirmations, to count how they were signed.
     *
     * @return array{list<array<string, mixed>>, list<\App\Modules\Telework\Models\Acknowledgement>}
     */
    private function documents(mixed $tenant, string $workCenterId): array
    {
        $documents = TeleworkDocument::query()->inForce()->where('work_center_id', $workCenterId)->orderBy('kind')->get();
        ['progress' => $progress, 'given' => $given] = $this->acknowledgements->withGiven(array_values($documents->filter(fn (TeleworkDocument $document): bool => $document->kind->needsAcknowledgement())->all())); // @pest-mutate-ignore: UnwrapArrayValues

        return [array_values($documents->map(fn (TeleworkDocument $document): array => [ // @pest-mutate-ignore: UnwrapArrayValues
            'numeral' => $document->kind->numeral(),
            'kind' => $document->kind->label(),
            'version' => $document->version,
            'publishedOn' => $this->day($document->created_at),
            'coveredItems' => array_map(fn (string $item): string => "{$item}) ".($document->kind->items()[$item] ?? ''), $document->covered_items),
            'missingItems' => array_values(array_map(fn (string $item): string => "{$item}) ".($document->kind->items()[$item] ?? ''), array_diff($document->kind->coverableItems(), $document->covered_items))),
            'acknowledgements' => $document->kind->needsAcknowledgement() ? ($progress[$document->id] ?? null) : null,
            'href' => route('tenant.telework.documents.file', [$tenant, $document->id]),
        ])->all()), $given];
    }

    /**
     * Per person, how many items they received, refused or have yet to confirm, and when the last was delivered; and of all
     * the answers, how many were signed and how many not (for the signatures of the dossier).
     *
     * @param  \Illuminate\Support\Collection<int, Teleworker>  $people
     * @param  Closure(Teleworker): string  $nameOf
     * @return array{0: list<array<string, mixed>>, 1: array{signed: int, unsigned: int}}
     */
    private function equipment($people, Closure $nameOf): array
    {
        $tally = [];
        $answered = ['signed' => 0, 'unsigned' => 0];

        $rows = EquipmentItem::query()->toBase()->whereIn('teleworker_id', array_values($people->map(fn (Teleworker $person): string => $person->id)->all())) // @pest-mutate-ignore: UnwrapArrayValues
            ->groupBy('teleworker_id', 'status')->selectRaw('teleworker_id, status, count(*) as total, count(signature_id) as signed, max(delivered_on) as last')->get();

        foreach ($rows as $row) {
            // The checks only narrow the types of a raw row: the database always gives strings and an integer.
            if (is_string($row->teleworker_id) && is_string($row->status) && is_int($row->total) && is_int($row->signed)) { // @pest-mutate-ignore: BooleanAndToBooleanOr
                $tally[$row->teleworker_id][$row->status] = $row->total;
                // Only an answer is signed or not; an item still pending has none.
                $row->status === EquipmentStatus::Pending->value || $answered = ['signed' => $answered['signed'] + $row->signed, 'unsigned' => $answered['unsigned'] + $row->total - $row->signed];
                $last = $tally[$row->teleworker_id]['last'] ?? null;
                // On a tie both dates are the same.
                $tally[$row->teleworker_id]['last'] = is_string($row->last) && ($last === null || $row->last > $last) ? $row->last : $last; // @pest-mutate-ignore: GreaterToGreaterOrEqual
            }
        }

        return [array_values($people->map(fn (Teleworker $person): array => [ // @pest-mutate-ignore: UnwrapArrayValues
            'person' => $nameOf($person),
            'received' => $tally[$person->id]['received'] ?? 0,
            'refused' => $tally[$person->id]['refused'] ?? 0,
            'pending' => $tally[$person->id]['pending'] ?? 0,
            'lastDeliveredOn' => $tally[$person->id]['last'] ?? null,
            // RH's reason for handing nothing: shown as written, never as covering 5.7 (criterio C-22).
            'noEquipmentReason' => $person->no_equipment_reason,
        ])->all()), $answered];
    }

    /**
     * The trainings of the last twelve months (8.1) with how many people attended.
     *
     * @return list<array<string, mixed>>
     */
    private function trainings(string $workCenterId, CarbonImmutable $now): array
    {
        $since = $now->setTimezone(config()->string('app.display_timezone'))->subMonthsNoOverflow(self::TRAINING_MONTHS)->toDateString();

        return array_values(Training::query()->where('work_center_id', $workCenterId)->where('held_on', '>=', $since)->withCount('attendees') // @pest-mutate-ignore: UnwrapArrayValues
            ->orderByDesc('held_on')->orderBy('id')->get()
            ->map(fn (Training $training): array => [
                'heldOn' => $training->held_on->toDateString(),
                'modality' => $training->modality->label(),
                'topics' => array_map(fn ($topic): string => $topic->label(), $training->topics),
                'attendees' => $training->attendees_count,
            ])->all());
    }

    /**
     * The people whose yearly training lapsed (5.9), with the day it was due.
     *
     * @param  \Illuminate\Support\Collection<int, Teleworker>  $people
     * @param  Closure(Teleworker): string  $nameOf
     * @return list<array<string, mixed>>
     */
    private function overdue($people, Closure $nameOf, CarbonImmutable $now): array
    {
        $schedule = $this->training->schedule(array_values($people->all())); // @pest-mutate-ignore: UnwrapArrayValues
        $today = $now->setTimezone(config()->string('app.display_timezone'))->startOfDay();
        $late = [];

        foreach ($people as $person) {
            $due = $schedule[$person->id]['due'];

            if ($this->training->standing($due, $today) === TrainingStanding::Overdue) {
                $late[] = ['person' => $nameOf($person), 'dueOn' => $due->toDateString()];
            }
        }

        return $late;
    }

    /**
     * The notices of the center's people by kind, and how many were reviewed: counts only, never what they say.
     *
     * @return array<string, mixed>
     */
    private function notices(string $workCenterId): array
    {
        $kinds = [];
        $reviewed = 0;
        $pending = 0;

        $rows = WorkerNotice::query()->toBase()->whereIn('teleworker_id', Teleworker::query()->where('work_center_id', $workCenterId)->select('id'))
            ->groupBy('kind')->groupByRaw('reviewed_at is not null')->selectRaw('kind, (reviewed_at is not null) as done, count(*) as total')->get();

        foreach ($rows as $row) {
            if (is_string($row->kind) && is_int($row->total)) { // @pest-mutate-ignore: BooleanAndToBooleanOr
                $kinds[$row->kind] = ($kinds[$row->kind] ?? 0) + $row->total;
                $row->done ? $reviewed += $row->total : $pending += $row->total;
            }
        }

        return [
            'byKind' => array_values(array_filter(array_map(
                // A kind nobody used is dropped by the filter below whether it counts 0 or -1.
                fn (NoticeKind $kind): array => ['label' => $kind->label(), 'count' => $kinds[$kind->value] ?? 0], // @pest-mutate-ignore: DecrementInteger
                NoticeKind::cases(),
            ), fn (array $row): bool => $row['count'] > 0)),
            'reviewed' => $reviewed,
            'pending' => $pending,
        ];
    }

    /**
     * The Comisión: the date of its act and the names of those who still hold a reviewing role.
     *
     * @return array<string, mixed>|null
     */
    private function committee(mixed $tenant, string $workCenterId): ?array
    {
        $committee = SafetyCommittee::query()->where('work_center_id', $workCenterId)->first();

        if ($committee === null) {
            return null;
        }

        $assigned = CommitteeAssignment::query()->where('work_center_id', $workCenterId)->pluck('user_id')->all();

        return [
            'constitutedOn' => $committee->constituted_on->toDateString(),
            'members' => array_values(array_map(
                fn (MemberSummary $member): string => $member->name,
                array_filter($this->members->reviewers(), fn (MemberSummary $member): bool => in_array($member->userId, $assigned, true)),
            )),
            'actHref' => $committee->act_path === null ? null : route('tenant.telework.committee.act', [$tenant, $workCenterId]),
        ];
    }

    /**
     * How many checklists were answered and how many photos came with them: counted, never listed, with the way back into
     * the application where the Comisión reads them.
     *
     * @return array<string, mixed>
     */
    private function evidence(mixed $tenant, string $workCenterId): array
    {
        $applications = ChecklistApplication::query()->whereNotNull('submitted_at')->whereNull('cancelled_at')
            ->whereIn('workplace_id', Workplace::query()->whereIn('teleworker_id', Teleworker::query()->where('work_center_id', $workCenterId)->select('id'))->select('id'));

        return [
            'checklists' => (clone $applications)->count(),
            'photos' => ChecklistPhoto::query()->whereIn('application_id', (clone $applications)->select('id'))->count(),
            'href' => route('tenant.telework.reviews.index', [$tenant, $workCenterId]),
        ];
    }

    /** A calendar day in the company's display time zone. */
    private function day(CarbonInterface $moment): string
    {
        return CarbonImmutable::instance($moment)->setTimezone(config()->string('app.display_timezone'))->toDateString();
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\CriterionVerdict;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\RequisitionApproval;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The pages of «Contratación» as a boss of the portal reads them (design §6.4, §6.9): their start (counts and their next
 * interview, never a candidate's name), the candidates of one of their vacancies, and one candidate with what they need to
 * interview: the CV by name, the answers, the reading of the AI without its quotes, the kit and the scorecards the boss may
 * read (Scorecard::visibleTo, the notes only their own). Never contact data, the text read from a CV, other applications
 * of the person, the offer or the history.
 *
 * @phpstan-type VacancyRow array{id: string, title: string, status: string, candidates: int, openings: int, filled: int, pending: int}
 * @phpstan-type RequisitionRow array{id: string, title: string, openings: int, status: string, requestedOn: string, decidedOn: string|null, note: string|null, form: array{jobTitle: string, openingsCount: int, reason: string, justification: string}|null}
 * @phpstan-type CandidateRow array{applicationId: string, name: string, stage: string, appliedOn: string, waitsForMe: bool}
 */
final readonly class HiringPortalPage
{
    public const int PER_PAGE = 10;

    public const int CANDIDATES_PER_PAGE = 20;

    public function __construct(private HiringScope $scope, private CandidateProfile $profile) {}

    /**
     * @return array<string, mixed>
     */
    public function home(string $employeeId): array
    {
        return [
            'nextInterview' => $this->nextInterview($employeeId),
            'vacancies' => $this->vacancies($employeeId),
            'requisitions' => $this->requisitions($employeeId),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function vacancy(string $employeeId, Vacancy $vacancy, string $search): array
    {
        $query = $this->scope->applications($employeeId)->where('vacancy_id', $vacancy->id)->where('disposition', Disposition::Active);

        if (trim($search) !== '') {
            $query->whereIn('candidate_id', Candidate::query()->select('id')->matching(['name'], $search));
        }

        $page = $query->orderBy('applied_at')->orderBy('id')->paginate(self::CANDIDATES_PER_PAGE)->withQueryString();
        $applications = $page->getCollection();
        $names = Candidate::query()->whereIn('id', $applications->pluck('candidate_id')->all())->pluck('name', 'id');
        $stages = PipelineStage::query()->where('vacancy_id', $vacancy->id)->pluck('name', 'id');
        $waiting = $this->scope->unscored($employeeId)->whereIn('application_id', $applications->pluck('id')->all())->pluck('application_id')->all();
        $zone = config()->string('app.display_timezone');

        return [
            'vacancy' => ['id' => $vacancy->id, 'title' => $vacancy->title, 'status' => $vacancy->status->value],
            'filters' => ['q' => $search],
            'candidates' => $page->through(fn (Application $application): array => [
                'applicationId' => $application->id,
                'name' => self::text($names->get($application->candidate_id)),
                'stage' => self::text($stages->get($application->pipeline_stage_id)),
                'appliedOn' => $application->applied_at->setTimezone($zone)->toDateString(),
                'waitsForMe' => in_array($application->id, $waiting, true),
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function application(string $employeeId, Application $application): array
    {
        $key = HiringScope::key($employeeId);
        $vacancy = Vacancy::query()->findOrFail($application->vacancy_id, ['id', 'title']);
        $interviews = Interview::query()->where('application_id', $application->id)->get(['id', 'pipeline_stage_id']);
        $next = Interview::query()->where('application_id', $application->id)->whereNull('cancelled_at')->where('starts_at', '>=', now())
            ->whereIn('id', InterviewInterviewer::query()->select('interview_id')->where('interviewer_key', $key))->orderBy('starts_at')->first();

        return ['candidate' => [
            'applicationId' => $application->id,
            'name' => self::text(Candidate::query()->whereKey($application->candidate_id)->value('name')),
            'vacancyId' => $vacancy->id,
            'vacancyTitle' => $vacancy->title,
            'stage' => self::text(PipelineStage::query()->whereKey($application->pipeline_stage_id)->value('name')),
            'interview' => $next === null ? null : ['when' => $this->profile->when($next->starts_at), 'location' => $next->location, 'meetingUrl' => $next->meeting_url],
            'cv' => ($cv = self::cv($application)) === null ? null : ['name' => $cv->original_name],
            'answers' => array_map(fn (array $answer): array => ['question' => $answer['question'], 'answer' => $answer['answer']], $this->profile->answers($application)),
            'ai' => $this->ai($application),
            'evaluation' => $this->profile->evaluation($application, $key),
            'scorecards' => $this->scorecards($interviews, $key),
        ]];
    }

    /** The CV the candidate sent last. */
    public static function cv(Application $application): ?CandidateFile
    {
        return CandidateFile::query()->where('candidate_id', $application->candidate_id)->where('kind', 'cv')->orderByDesc('created_at')->orderByDesc('id')
            ->first(['id', 'tenant_id', 'path', 'original_name']);
    }

    /**
     * The interview of theirs that comes next and still waits for their scorecard: when, where and for which vacancy.
     *
     * @return array{applicationId: string, vacancyTitle: string, when: string, location: string|null}|null
     */
    private function nextInterview(string $employeeId): ?array
    {
        $interview = $this->scope->unscored($employeeId)->where('starts_at', '>=', now())
            ->whereIn('application_id', $this->scope->applications($employeeId)->select('id'))->orderBy('starts_at')->first();

        if ($interview === null) {
            return null;
        }

        $vacancyId = Application::query()->whereKey($interview->application_id)->value('vacancy_id');

        return [
            'applicationId' => $interview->application_id,
            'vacancyTitle' => self::text(Vacancy::query()->whereKey($vacancyId)->value('title')),
            'when' => $this->profile->when($interview->starts_at),
            'location' => $interview->location,
        ];
    }

    /**
     * Their vacancies still open, paused or in draft, the newest first: how many candidates are in the process, how many of
     * its openings are filled and how many of their scorecards wait.
     *
     * @return LengthAwarePaginator<int, VacancyRow>
     */
    private function vacancies(string $employeeId): LengthAwarePaginator
    {
        $page = $this->scope->vacancies($employeeId)->where('status', '!=', VacancyStatus::Closed)->orderByDesc('created_at')->orderBy('id')
            ->paginate(self::PER_PAGE, ['id', 'title', 'status'], 'vacancies')->withQueryString();
        $ids = $page->getCollection()->pluck('id')->all();
        $candidates = Application::query()->whereIn('vacancy_id', $ids)->where('disposition', Disposition::Active)->toBase()
            ->selectRaw('vacancy_id, count(*) as total')->groupBy('vacancy_id')->pluck('total', 'vacancy_id')->all();
        $openings = VacancyOpening::query()->whereIn('vacancy_id', $ids)->toBase()
            ->selectRaw('vacancy_id, count(*) as total, count(filled_by_application_id) as filled')->groupBy('vacancy_id')->get()->keyBy('vacancy_id')->all();
        $pending = Application::query()->whereIn('id', $this->scope->unscored($employeeId)->select('application_id'))->whereIn('vacancy_id', $ids)->toBase()
            ->selectRaw('vacancy_id, count(*) as total')->groupBy('vacancy_id')->pluck('total', 'vacancy_id')->all();
        $count = fn (mixed $value): int => is_numeric($value) ? (int) $value : 0;

        return $page->through(fn (Vacancy $vacancy): array => [
            'id' => $vacancy->id,
            'title' => $vacancy->title,
            'status' => $vacancy->status->value,
            'candidates' => $count($candidates[$vacancy->id] ?? 0),
            'openings' => $count(isset($openings[$vacancy->id]) ? $openings[$vacancy->id]->total ?? 0 : 0),
            'filled' => $count(isset($openings[$vacancy->id]) ? $openings[$vacancy->id]->filled ?? 0 : 0),
            'pending' => $count($pending[$vacancy->id] ?? 0),
        ]);
    }

    /**
     * The requisitions they asked for, the newest first, with what RH answered; one sent back with what to change brings
     * what they wrote, to edit it.
     *
     * @return LengthAwarePaginator<int, RequisitionRow>
     */
    private function requisitions(string $employeeId): LengthAwarePaginator
    {
        $page = Requisition::query()->where('requested_by_employee_id', $employeeId)->orderByDesc('created_at')->orderBy('id')
            ->paginate(self::PER_PAGE, ['*'], 'requisitions')->withQueryString();
        $notes = RequisitionApproval::query()->whereIn('requisition_id', $page->getCollection()->pluck('id')->all())->whereNotNull('note')->pluck('note', 'requisition_id')->all();
        $zone = config()->string('app.display_timezone');

        return $page->through(fn (Requisition $requisition): array => [
            'id' => $requisition->id,
            'title' => $requisition->job_title,
            'openings' => $requisition->openings_count,
            'status' => $requisition->status->value,
            'requestedOn' => $requisition->created_at->setTimezone($zone)->toDateString(),
            'decidedOn' => $requisition->decided_at?->setTimezone($zone)->toDateString(),
            'note' => $requisition->change_note ?? (isset($notes[$requisition->id]) && is_string($notes[$requisition->id]) ? $notes[$requisition->id] : null),
            'form' => $requisition->status !== RequisitionStatus::ChangesRequested ? null : [
                'jobTitle' => $requisition->job_title, 'openingsCount' => $requisition->openings_count,
                'reason' => $requisition->reason, 'justification' => $requisition->justification,
            ],
        ]);
    }

    /**
     * The latest reading of the AI when there is one, criterion by criterion: only the verdict, never what it quoted.
     *
     * @return array{met: int, of: int, criteria: list<array{text: string, verdict: string}>}|null
     */
    private function ai(Application $application): ?array
    {
        $latest = AiAssessment::query()->where('application_id', $application->id)->orderByDesc('created_at')->orderByDesc('id')->first();

        if ($latest === null) {
            return null;
        }

        $criteria = JobCriterion::query()->where('vacancy_id', $application->vacancy_id)->orderBy('position')->get(['id', 'text']);
        $verdicts = [];

        foreach ($latest->verdicts as $verdict) {
            $kind = CriterionVerdict::tryFrom(self::text($verdict['verdict'] ?? null));
            $id = self::text($verdict['criterion_id'] ?? null);

            if ($kind !== null && ! isset($verdicts[$id])) {
                $verdicts[$id] = $kind->value;
            }
        }

        $read = [];

        foreach ($criteria as $criterion) {
            if (isset($verdicts[$criterion->id])) {
                $read[] = ['text' => $criterion->text, 'verdict' => $verdicts[$criterion->id]];
            }
        }

        return ['met' => $latest->met_count, 'of' => $latest->criteria_count, 'criteria' => $read];
    }

    /**
     * The scorecards sent of the interviews of the application that the boss may read: none before they send theirs, and of
     * the others only who, at which stage, the overall call and the average; the notes only their own (ruling R21).
     *
     * @param  Collection<int, Interview>  $interviews
     * @return list<array{who: string, stage: string, recommendation: string, average: float|null, notes: string|null}>
     */
    private function scorecards(Collection $interviews, string $key): array
    {
        $cards = Scorecard::query()->visibleTo($key)->whereIn('interview_id', $interviews->pluck('id')->all())->orderBy('submitted_at')
            ->get(['id', 'interview_id', 'interviewer_key', 'scores', 'recommendation', 'notes', 'submitted_at']);
        $stages = PipelineStage::query()->whereIn('id', $interviews->pluck('pipeline_stage_id')->all())->pluck('name', 'id');
        $names = $this->profile->names($cards->pluck('interviewer_key')->all());

        return array_values($cards->map(fn (Scorecard $card): array => [
            'who' => $names[$card->interviewer_key] ?? '',
            'stage' => self::text($stages->get(self::text($interviews->firstWhere('id', $card->interview_id)?->pipeline_stage_id))),
            'recommendation' => $card->recommendation->value,
            'average' => $card->scores === [] ? null : round(array_sum($card->scores) / count($card->scores), 2),
            'notes' => $card->notesFor($key, true),
        ])->all());
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}

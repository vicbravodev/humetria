<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Models\User;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\CriterionVerdict;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\QuestionType;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RejectionReason;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyInterviewer;
use App\Modules\Recruitment\Models\VacancyQuestion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The page of one candidate as RH reads it: who they are and how to reach them, every CV they sent (the latest is the
 * current one), each application, and for the one in focus its history, answers, scorecards sent, the latest reading of the
 * AI and the latest offer; then what they consented to and their open ARCO requests. Never the text read from a CV, the
 * path of a file; of an employee, only the name. Whoever looks is `$viewer` (`user:{id}`): on an interview they have not
 * scored yet they see who sent theirs, never what it says; the notes of a scorecard follow ruling R21 (Scorecard::notesFor).
 *
 * @phpstan-type Moment array{at: CarbonImmutable, what: string, who: string}
 */
final readonly class CandidateProfile
{
    private const array WEEKDAYS = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb']; // @pest-mutate-ignore: RemoveArrayItem

    private const array MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic']; // @pest-mutate-ignore: RemoveArrayItem

    private const array STAGE_LABELS = [
        'applied' => 'Postulados', 'screening' => 'Filtro', 'interview' => 'Entrevista', // @pest-mutate-ignore: RemoveArrayItem
        'assessment' => 'Evaluación', 'offer' => 'Oferta', 'hired' => 'Contratados', // @pest-mutate-ignore: RemoveArrayItem
    ];

    public function __construct(private Roster $roster, private VacancyTeam $team, private ProfileOffer $offer) {}

    /** The application asked for when it is of this person, else their latest. */
    public function focus(Candidate $candidate, string $asked): ?Application
    {
        $applications = Application::query()->where('candidate_id', $candidate->id);

        $chosen = Str::isUuid($asked) ? (clone $applications)->whereKey($asked)->first() : null;

        return $chosen ?? $applications->orderByDesc('applied_at')->orderByDesc('id')->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function show(Candidate $candidate, ?Application $focus, string $viewer): array
    {
        $applications = Application::query()->where('candidate_id', $candidate->id)->orderByDesc('applied_at')->orderByDesc('id')
            ->get(['id', 'vacancy_id', 'pipeline_stage_id', 'source_id', 'disposition', 'applied_at']);
        $titles = Vacancy::query()->whereIn('id', $applications->pluck('vacancy_id')->all())->pluck('title', 'id');
        $stages = PipelineStage::query()->whereIn('vacancy_id', $applications->pluck('vacancy_id')->all())->orderBy('position')->get(['id', 'vacancy_id', 'name', 'type', 'position']);

        $source = $focus === null ? '' : self::text(Source::query()->whereKey($focus->source_id)->value('name'));
        $focusStages = $focus === null ? new Collection : $stages->where('vacancy_id', $focus->vacancy_id)->values();

        return [
            'candidate' => [
                'id' => $candidate->id, 'name' => $candidate->name, 'email' => $candidate->email, 'mobile' => $candidate->mobile,
                'linkedinUrl' => $candidate->linkedin_url, 'internal' => $candidate->employee_id !== null,
            ],
            'focus' => $focus === null ? null : $this->focused($focus, $titles->get($focus->vacancy_id), $focusStages, $source),
            'applications' => $applications->map(fn (Application $application): array => [
                'id' => $application->id,
                'vacancyTitle' => self::text($titles->get($application->vacancy_id)),
                'stage' => $stages->firstWhere('id', $application->pipeline_stage_id)->name ?? '',
                'disposition' => $application->disposition->value,
                'appliedOn' => self::day($application->applied_at),
                'current' => $application->id === $focus?->id,
            ])->values()->all(),
            'history' => $focus === null ? [] : $this->history($focus, $focusStages, $source),
            'answers' => $focus === null ? [] : $this->answers($focus),
            'cvs' => CandidateFile::query()->where('candidate_id', $candidate->id)->where('kind', 'cv')->orderByDesc('created_at')->orderByDesc('id')
                ->get(['id', 'original_name', 'bytes', 'text_status', 'created_at'])
                ->map(fn (CandidateFile $file): array => ['id' => $file->id, 'name' => $file->original_name, 'bytes' => $file->bytes, 'uploadedOn' => self::day($file->created_at), 'readable' => $file->text_status === 'ok'])
                ->values()->all(),
            'ai' => $focus === null ? null : $this->ai($focus),
            'scorecards' => $focus === null ? [] : $this->scorecards($focus, $viewer),
            'interviews' => $focus === null ? [] : $this->interviews($focus, $viewer),
            'evaluation' => $focus === null ? null : $this->evaluation($focus, $viewer),
            'scheduling' => $focus === null || $focus->disposition !== Disposition::Active ? null : $this->scheduling($focus, $focusStages),
            ...$this->offer->of($focus),
            'privacy' => $this->privacy($candidate),
            // The active reasons of the catalog, for «Rechazar con motivo».
            'reasons' => RejectionReason::query()->whereNull('archived_at')->orderBy('position')->get(['id', 'name'])
                ->map(fn (RejectionReason $reason): array => ['value' => $reason->id, 'label' => $reason->name])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, PipelineStage>  $stages  of its vacancy, in order
     * @return array<string, mixed>
     */
    private function focused(Application $focus, mixed $title, Collection $stages, string $source): array
    {
        $current = $stages->firstWhere('id', $focus->pipeline_stage_id);
        // The next stage a person may move it to from here: never the offer nor the hire, which have their own steps.
        $next = $focus->disposition !== Disposition::Active || $current === null ? null
            : $stages->first(fn (PipelineStage $stage): bool => $stage->position > $current->position && ! in_array($stage->type, [StageType::Offer, StageType::Hired], true));

        return [
            'id' => $focus->id,
            'vacancyId' => $focus->vacancy_id,
            'vacancyTitle' => self::text($title),
            'stage' => $current->name ?? '',
            'stageType' => $current?->type->value,
            'disposition' => $focus->disposition->value,
            'appliedOn' => self::day($focus->applied_at),
            'source' => $source,
            'nextStage' => $next === null ? null : ['id' => $next->id, 'name' => $next->name],
        ];
    }

    /**
     * What happened to the application, the newest first: each step as its event says, in the stage it went to, with who
     * did it; and each reading of the AI.
     *
     * @param  Collection<int, PipelineStage>  $stages
     * @return list<array{when: string, what: string, who: string}>
     */
    private function history(Application $focus, Collection $stages, string $source): array
    {
        $transitions = StageTransition::query()->where('application_id', $focus->id)->orderBy('occurred_at')->orderBy('created_at')->get(['event', 'to_type', 'to_stage_id', 'actor_key', 'occurred_at']);
        $readings = AiAssessment::query()->where('application_id', $focus->id)->get(['met_count', 'criteria_count', 'requested_by_user_id', 'created_at']);
        $names = $this->names([...$transitions->pluck('actor_key')->filter()->all(), ...$readings->map(fn (AiAssessment $ai): string => "user:{$ai->requested_by_user_id}")->all()]);
        $moments = [];

        foreach ($transitions as $transition) {
            $stage = $stages->firstWhere('id', $transition->to_stage_id)->name ?? $this->stageName($stages, $transition->to_type);
            $actor = $transition->actor_key ?? '';
            $who = $actor === 'candidate' ? 'La persona candidata' : ($names[$actor] ?? 'Alguien del equipo');
            $moments[] = ['at' => $transition->occurred_at, ...match ($transition->event) {
                TransitionEvent::Applied => $actor === 'candidate' ? ['what' => 'Se postuló', 'who' => $source] : ['what' => 'Lo agregaron al proceso', 'who' => $who],
                TransitionEvent::Moved => ['what' => "Pasó a {$stage}", 'who' => $who],
                TransitionEvent::Rejected => ['what' => "Rechazada en {$stage}", 'who' => $who],
                TransitionEvent::Restored => ['what' => "Volvió al proceso en {$stage}", 'who' => $who],
                TransitionEvent::Withdrawn => ['what' => 'Se retiró del proceso', 'who' => $who],
                TransitionEvent::Offer => ['what' => "Pasó a {$stage} al enviarle la oferta", 'who' => $who],
                TransitionEvent::Accepted => ['what' => 'Aceptó la oferta', 'who' => $who],
                TransitionEvent::Declined => ['what' => 'Declinó la oferta', 'who' => $who],
                TransitionEvent::Hired => ['what' => 'Lo contrataron', 'who' => $who],
                TransitionEvent::Closed => ['what' => "Terminó en {$stage} al cerrarse la vacante", 'who' => $who],
            }];
        }

        foreach ($readings as $reading) {
            $moments[] = ['at' => $reading->created_at, 'what' => "Evaluación de la IA: cumple {$reading->met_count} de {$reading->criteria_count}", 'who' => 'La pidió '.($names["user:{$reading->requested_by_user_id}"] ?? 'alguien del equipo')];
        }

        usort($moments, fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return array_map(fn (array $moment): array => ['when' => self::moment($moment['at']), 'what' => $moment['what'], 'who' => $moment['who']], $moments);
    }

    /**
     * The answers to the questions of the vacancy, in their order; a file question names the file it took.
     *
     * @return list<array{question: string, answer: string, fileId: string|null}>
     */
    public function answers(Application $focus): array
    {
        $given = $focus->answers ?? [];
        $questions = VacancyQuestion::query()->where('vacancy_id', $focus->vacancy_id)->orderBy('position')->get(['id', 'text', 'type']);
        $files = CandidateFile::query()->where('candidate_id', $focus->candidate_id)->where('kind', 'attachment')
            ->whereIn('id', $questions->where('type', QuestionType::File)->map(fn (VacancyQuestion $question): mixed => $given[$question->id] ?? null)->filter(fn (mixed $id): bool => is_string($id) && Str::isUuid($id))->values()->all())
            ->pluck('original_name', 'id');
        $answers = [];

        foreach ($questions as $question) {
            $value = $given[$question->id] ?? null;

            if (! is_string($value) || $value === '') {
                continue;
            }

            $answers[] = match ($question->type) {
                QuestionType::File => ['question' => $question->text, 'answer' => self::text($files->get($value)), 'fileId' => $files->has($value) ? $value : null],
                QuestionType::YesNo => ['question' => $question->text, 'answer' => $value === 'yes' ? 'Sí' : 'No', 'fileId' => null],
                default => ['question' => $question->text, 'answer' => $value, 'fileId' => null],
            };
        }

        return $answers;
    }

    /**
     * The latest reading of the AI, criterion by criterion in the order of the profile; a verdict of a criterion that no
     * longer exists, or one the code does not know, is left out.
     *
     * @return array<string, mixed>|null
     */
    private function ai(Application $focus): ?array
    {
        $latest = AiAssessment::query()->where('application_id', $focus->id)->orderByDesc('created_at')->orderByDesc('id')->first();

        if ($latest === null) {
            return null;
        }

        $criteria = JobCriterion::query()->where('vacancy_id', $focus->vacancy_id)->orderBy('position')->get(['id', 'text', 'kind', 'position']);
        $read = [];

        foreach ($latest->verdicts as $verdict) {
            $criterion = $criteria->firstWhere('id', $verdict['criterion_id'] ?? null);
            $kind = CriterionVerdict::tryFrom(self::text($verdict['verdict'] ?? null));

            if ($criterion !== null && $kind !== null && ! isset($read[$criterion->id])) {
                $quote = $verdict['quote'] ?? null;
                $read[$criterion->id] = ['position' => $criterion->position, 'text' => $criterion->text, 'kind' => $criterion->kind->value, 'verdict' => $kind->value, 'quote' => is_string($quote) ? $quote : null];
            }
        }

        usort($read, fn (array $a, array $b): int => $a['position'] <=> $b['position']);
        $count = fn (CriterionVerdict $verdict): int => count(array_filter($read, fn (array $row): bool => $row['verdict'] === $verdict->value));

        return [
            'when' => self::date($latest->created_at), 'model' => $latest->model,
            'requestedBy' => $this->names(["user:{$latest->requested_by_user_id}"])["user:{$latest->requested_by_user_id}"] ?? '',
            'met' => $latest->met_count, 'of' => $latest->criteria_count,
            'partial' => $count(CriterionVerdict::Partial), 'notMet' => $count(CriterionVerdict::DoesNotMeet), 'noData' => $count(CriterionVerdict::NoData),
            'criteria' => array_map(fn (array $row): array => ['text' => $row['text'], 'kind' => $row['kind'], 'verdict' => $row['verdict'], 'quote' => $row['quote']], $read),
        ];
    }

    /**
     * The scorecards sent of its interviews that the viewer may read: who, at which stage, their overall call and their
     * average, and the notes when the viewer may read them (R21: their own, or every one of an interview they are not on).
     * RH reads them all, except on an interview where they interview and have not sent theirs (Scorecard::visibleTo).
     *
     * @return list<array{who: string, stage: string, recommendation: string, average: float|null, notes: string|null}>
     */
    private function scorecards(Application $focus, string $viewer): array
    {
        $interviews = Interview::query()->where('application_id', $focus->id)->pluck('pipeline_stage_id', 'id');
        $cards = $this->readable(array_values(array_map(self::text(...), $interviews->keys()->all())), $viewer)->orderBy('submitted_at')
            ->get(['id', 'interview_id', 'interviewer_key', 'scores', 'recommendation', 'notes', 'submitted_at']);
        $stages = PipelineStage::query()->whereIn('id', $interviews->values()->all())->pluck('name', 'id');
        $mine = InterviewInterviewer::query()->where('interviewer_key', $viewer)->whereIn('interview_id', $interviews->keys()->all())->pluck('interview_id')->all();
        $names = $this->names($cards->pluck('interviewer_key')->all());

        return array_values($cards->map(fn (Scorecard $card): array => [
            'who' => $names[$card->interviewer_key] ?? '',
            'stage' => self::text($stages->get(self::text($interviews->get($card->interview_id)))),
            'recommendation' => $card->recommendation->value,
            'average' => $card->scores === [] ? null : round(array_sum($card->scores) / count($card->scores), 2),
            'notes' => $card->notesFor($viewer, in_array($card->interview_id, $mine, true)),
        ])->all());
    }

    /**
     * The scorecards sent of these interviews the viewer may read: all of an interview they are not on, and of one they
     * are on, only once they sent theirs.
     *
     * @param  list<string>  $interviewIds
     * @return Builder<Scorecard>
     */
    private function readable(array $interviewIds, string $viewer): Builder
    {
        return Scorecard::query()->whereIn('interview_id', $interviewIds)->whereNotNull('submitted_at')->where(fn (Builder $query) => $query
            ->whereNotIn('interview_id', InterviewInterviewer::query()->select('interview_id')->where('interviewer_key', $viewer))
            ->orWhere(fn (Builder $mine) => $mine->visibleTo($viewer)));
    }

    /**
     * The interviews of the application, the earliest first: when, in the company's clock (also as the fields of «Cambiar
     * fecha»), where, whether it is still to come, and each interviewer by name with where their scorecard stands for the
     * viewer: still to send, sent and readable, or sent and hidden until the viewer sends theirs.
     *
     * @return list<array{id: string, stage: string, when: string, date: string, starts: string, ends: string, location: string|null, meetingUrl: string|null, upcoming: bool, interviewers: list<array{name: string, status: string}>}>
     */
    private function interviews(Application $focus, string $viewer): array
    {
        $interviews = Interview::query()->where('application_id', $focus->id)->whereNull('cancelled_at')->orderBy('starts_at')->get();
        $ids = array_values($interviews->map(fn (Interview $interview): string => $interview->id)->all());
        $stages = PipelineStage::query()->whereIn('id', $interviews->pluck('pipeline_stage_id')->all())->pluck('name', 'id');
        $people = InterviewInterviewer::query()->whereIn('interview_id', $ids)->get(['interview_id', 'interviewer_key']);
        $sent = Scorecard::query()->whereIn('interview_id', $ids)->whereNotNull('submitted_at')->get(['id', 'interview_id', 'interviewer_key']);
        $readable = $this->readable($ids, $viewer)->pluck('id')->all();
        $names = $this->names($people->pluck('interviewer_key')->all());
        $zone = config()->string('app.display_timezone');

        return array_values($interviews->map(function (Interview $interview) use ($stages, $zone, $people, $sent, $readable, $names): array {
            $starts = $interview->starts_at->setTimezone($zone);
            $team = $people->where('interview_id', $interview->id)->map(function (InterviewInterviewer $person) use ($interview, $sent, $readable, $names): array {
                $card = $sent->first(fn (Scorecard $card): bool => $card->interview_id === $interview->id && $card->interviewer_key === $person->interviewer_key);

                $status = match (true) { // @pest-mutate-ignore: TrueToFalse
                    $card === null => 'pending',
                    in_array($card->id, $readable, true) => 'shown',
                    default => 'hidden',
                };

                return ['name' => $names[$person->interviewer_key] ?? '', 'status' => $status];
            })->sortBy('name', SORT_LOCALE_STRING)->values()->all();

            return [
                'id' => $interview->id,
                'stage' => self::text($stages->get($interview->pipeline_stage_id)),
                'when' => $this->when($interview->starts_at),
                'date' => $starts->toDateString(), 'starts' => $starts->format('H:i'), 'ends' => $interview->ends_at->setTimezone($zone)->format('H:i'),
                'location' => $interview->location, 'meetingUrl' => $interview->meeting_url,
                'upcoming' => $interview->starts_at->isFuture(),
                'interviewers' => array_values($team),
            ];
        })->all());
    }

    /**
     * «Dar mi evaluación»: the earliest interview of the application the viewer is on and has not scored yet, with the
     * questions of the kit of its stage in their order; null when there is none.
     *
     * @return array{interviewId: string, title: string, questions: list<array{id: string, criterion: string, text: string, anchors: list<string>}>}|null
     */
    public function evaluation(Application $focus, string $viewer): ?array
    {
        $interview = Interview::query()->where('application_id', $focus->id)->whereNull('cancelled_at')
            ->whereIn('id', InterviewInterviewer::query()->select('interview_id')->where('interviewer_key', $viewer))
            ->whereNotIn('id', Scorecard::query()->select('interview_id')->where('interviewer_key', $viewer))
            ->orderBy('starts_at')->first();

        if ($interview === null) {
            return null;
        }

        $questions = KitQuestion::query()->whereIn('interview_kit_id', InterviewKit::query()->select('id')->where('pipeline_stage_id', $interview->pipeline_stage_id))
            ->orderBy('position')->get(['id', 'job_criterion_id', 'text', 'anchors']);
        $criteria = JobCriterion::query()->whereIn('id', $questions->pluck('job_criterion_id')->all())->pluck('text', 'id');

        return [
            'interviewId' => $interview->id,
            'title' => self::text(PipelineStage::query()->whereKey($interview->pipeline_stage_id)->value('name')).' · '.$this->when($interview->starts_at),
            'questions' => array_values($questions->map(fn (KitQuestion $question): array => [
                'id' => $question->id, 'criterion' => self::text($criteria->get($question->job_criterion_id)), 'text' => $question->text, 'anchors' => $question->anchors,
            ])->all()),
        ];
    }

    /** «mar 1 dic, 12:00», in the company's clock. */
    public function when(CarbonImmutable $at): string
    {
        $local = $at->setTimezone(config()->string('app.display_timezone'));

        return self::WEEKDAYS[$local->dayOfWeek].' '.self::date($at).', '.$local->format('G:i');
    }

    /**
     * What «Agendar entrevista» offers for an application still in the process: the interview stages of its vacancy (the
     * one it is in first), and who of its team may interview today.
     *
     * @param  Collection<int, PipelineStage>  $stages  of its vacancy, in order
     * @return array{stageId: string|null, stages: list<array{value: string, label: string}>, team: list<array{value: string, label: string, hint: string}>}
     */
    private function scheduling(Application $focus, Collection $stages): array
    {
        $interviewStages = $stages->where('type', StageType::Interview)->values();
        $team = VacancyInterviewer::query()->where('vacancy_id', $focus->vacancy_id)->get()->map(fn (VacancyInterviewer $member): string => $member->interviewer_key)->all();

        return [
            'stageId' => ($interviewStages->firstWhere('id', $focus->pipeline_stage_id) ?? $interviewStages->first())?->id,
            'stages' => array_values($interviewStages->map(fn (PipelineStage $stage): array => ['value' => $stage->id, 'label' => $stage->name])->all()),
            'team' => array_values(array_filter($this->team->interviewers(), fn (array $person): bool => in_array($person['value'], $team, true))),
        ];
    }

    /**
     * Whether the AI may read their CV, the latest consent of each purpose with the version of the notice, and the ARCO
     * requests still open.
     *
     * @return array<string, mixed>
     */
    private function privacy(Candidate $candidate): array
    {
        $consents = CandidateConsent::query()->where('candidate_id', $candidate->id)->orderByDesc('given_at')->orderByDesc('created_at')->get(['purpose', 'notice_version', 'given_at', 'revoked_at']);

        return [
            'ai' => match (true) { // @pest-mutate-ignore: TrueToFalse
                $candidate->aiAllowed() => 'allowed',
                $candidate->opposesAi() => 'opposed',
                default => 'pending',
            },
            'consents' => array_values(array_filter(array_map(function (ConsentPurpose $purpose) use ($consents): ?array {
                $latest = $consents->firstWhere('purpose', $purpose);

                return $latest === null ? null : ['purpose' => $purpose->value, 'version' => $latest->notice_version, 'givenOn' => self::day($latest->given_at), 'revoked' => $latest->revoked_at !== null];
            }, ConsentPurpose::cases()))),
            'requests' => DataRequest::owed()->where('candidate_id', $candidate->id)->orderBy('due_on')->get(['id', 'type', 'due_on'])
                ->map(fn (DataRequest $request): array => ['id' => $request->id, 'type' => $request->type->value, 'dueOn' => $request->due_on->toDateString()])->values()->all(),
        ];
    }

    /**
     * The names of the people behind actor keys: `user:{id}` from the accounts, `employee:{uuid}` from the roster; one query
     * each, and of an employee only the name.
     *
     * @param  array<array-key, mixed>  $keys
     * @return array<string, string> by key
     */
    public function names(array $keys): array
    {
        $users = [];
        $employees = [];

        foreach ($keys as $key) {
            $key = self::text($key);

            if (str_starts_with($key, 'user:') && ctype_digit(substr($key, 5))) {
                $users[] = (int) substr($key, 5);
            } elseif (str_starts_with($key, 'employee:')) {
                $employees[] = substr($key, 9);
            }
        }

        $names = [];

        foreach (User::query()->whereIn('id', array_values(array_unique($users)))->pluck('name', 'id') as $id => $name) {
            $names["user:{$id}"] = self::text($name);
        }

        foreach ($employees === [] ? [] : $this->roster->findMany(array_values(array_unique($employees))) as $id => $entry) {
            $names["employee:{$id}"] = $entry->name;
        }

        return $names;
    }

    /**
     * The name of the stage of that type in this vacancy; the name of the type when it has several or none.
     *
     * @param  Collection<int, PipelineStage>  $stages
     */
    private function stageName(Collection $stages, StageType $type): string
    {
        $named = $stages->where('type', $type);

        return $named->count() === 1 ? self::text($named->first()?->name) : self::STAGE_LABELS[$type->value];
    }

    /** «20 nov, 9:14», in the company's clock. */
    private static function moment(CarbonImmutable $at): string
    {
        $local = $at->setTimezone(config()->string('app.display_timezone'));

        return self::date($at).', '.$local->format('G:i');
    }

    /** «20 nov», in the company's clock. */
    private static function date(CarbonImmutable $at): string
    {
        $local = $at->setTimezone(config()->string('app.display_timezone'));

        return $local->day.' '.self::MONTHS[$local->month - 1];
    }

    /** The calendar day in the company's clock: «2026-11-18». */
    private static function day(CarbonImmutable $at): string
    {
        return $at->setTimezone(config()->string('app.display_timezone'))->toDateString();
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}

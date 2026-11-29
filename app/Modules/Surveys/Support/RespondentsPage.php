<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Actions\RecordAudit;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\Definition\Question;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * The view by person of an identified application: who answered, by name, 25 at a time and searched on the server, each
 * with every answer written out; by roster, also who was invited and has not answered. The names come from the roster by contract (no join) or from the name written by open
 * link. Each time it is opened goes to the audit log, with no answer. An anonymous survey has no such view: a 404.
 */
final readonly class RespondentsPage
{
    private const int PER_PAGE = 25; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private Roster $roster, private WorkCenters $centers, private RecordAudit $audit) {}

    /** @return array<string, mixed> */
    public function for(Survey $survey, Application $application, string $search, bool $pending = false): array
    {
        $roster = $application->entry === EntryChannel::Roster;
        // Who has not answered is known only by roster: an open link invites nobody.
        abort_unless($survey->mode === SurveyMode::Identified && ($roster || ! $pending), 404);
        $definition = SurveyDefinition::fromArray($application->version()->firstOrFail()->definition, $survey->mode);
        $questions = array_values(array_filter($definition->questions(), fn (Question $question): bool => $question->type !== QuestionType::Info));
        $page = match (true) { // @pest-mutate-ignore: TrueToFalse
            $pending => $this->pending($application, $search),
            $roster => $this->byRoster($application, $search, $questions),
            default => self::byName($application, $search, $questions),
        };
        $answered = IdentifiedResponse::query()->where('application_id', $application->id)->count();

        $this->audit->handle('surveys.respondents_viewed', $application, ['survey_id' => $survey->id]);
        Log::info('surveys.respondents_viewed', ['survey_id' => $survey->id, 'application_id' => $application->id]);

        return [
            'survey' => ['id' => $survey->id, 'name' => $survey->name],
            'application' => ['id' => $application->id, 'name' => $application->name, 'status' => $application->status->value, 'entry' => $application->entry->value],
            'answered' => $answered,
            'tabs' => ['answered' => $answered, 'pending' => $roster ? self::pendingIds($application)->count() : null],
            'keyQuestions' => self::keyQuestions($definition, $questions),
            'respondents' => $page,
            'filters' => ['q' => $search, 'show' => $pending ? 'pending' : 'answered'],
        ];
    }

    /**
     * @param  list<Question>  $questions
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function byRoster(Application $application, string $search, array $questions): LengthAwarePaginator
    {
        // Ceiling: every id of who answered is held in memory to ask the roster by contract; fine for thousands, page it past that.
        $answered = array_values(array_filter(IdentifiedResponse::query()->where('application_id', $application->id)->pluck('employee_id')->all(), is_string(...)));
        $people = $this->roster->page(new RosterQuery(employeeIds: $answered, search: $search), self::PER_PAGE);
        $ids = array_map(fn (RosterEntry $person): string => $person->id, $people->items());
        $responses = IdentifiedResponse::query()->where('application_id', $application->id)->whereIn('employee_id', $ids)->get()->keyBy('employee_id');
        $centers = $this->centerNames();

        return $people->through(fn (RosterEntry $person): array => self::row($responses->get($person->id), $person->name, self::where($person, $centers), $questions));
    }

    /**
     * Who was invited, the invitation standing, and has not answered: by name, a page at a time; no answer to show.
     *
     * @return LengthAwarePaginator<int, array{id: string, name: string, where: string, submittedOn: null, answers: array{}}>
     */
    private function pending(Application $application, string $search): LengthAwarePaginator
    {
        // Same ceiling: every pending id in memory, to ask the roster by contract without a join.
        $ids = array_values(array_filter(self::pendingIds($application)->pluck('employee_id')->all(), is_string(...)));
        $centers = $this->centerNames();

        return $this->roster->page(new RosterQuery(employeeIds: $ids, search: $search), self::PER_PAGE)
            ->through(fn (RosterEntry $person): array => ['id' => $person->id, 'name' => $person->name, 'where' => self::where($person, $centers), 'submittedOn' => null, 'answers' => []]);
    }

    /** @return Builder<Invitation> */
    private static function pendingIds(Application $application): Builder
    {
        return Invitation::query()->where('application_id', $application->id)->invited()->where('answered', false);
    }

    /** @return array<string, string> */
    private function centerNames(): array
    {
        $centers = [];
        foreach ($this->centers->all() as $center) {
            $centers[$center->id] = $center->name;
        }

        return $centers;
    }

    /** @param  array<string, string>  $centers */
    private static function where(RosterEntry $person, array $centers): string
    {
        return implode(' · ', array_filter([$person->areaName, $centers[$person->workCenterId] ?? null]));
    }

    /**
     * @param  list<Question>  $questions
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private static function byName(Application $application, string $search, array $questions): LengthAwarePaginator
    {
        return IdentifiedResponse::query()->where('application_id', $application->id)->whereNotNull('respondent_name')
            ->matching(['respondent_name'], $search)
            ->orderBy('respondent_name')->orderBy('id')
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(fn (IdentifiedResponse $response): array => self::row($response, $response->respondent_name ?? '', null, $questions));
    }

    /**
     * @param  list<Question>  $questions
     * @return array<string, mixed>
     */
    private static function row(?IdentifiedResponse $response, string $name, ?string $where, array $questions): array
    {
        $answers = $response->answers ?? [];

        return [
            'id' => $response->id ?? '',
            'name' => $name,
            'where' => $where === '' ? null : $where,
            'submittedOn' => $response?->submitted_at->setTimezone(config()->string('app.display_timezone'))->isoFormat('D [de] MMMM') ?? '',
            'answers' => array_map(fn (Question $question): array => ['key' => $question->key, 'title' => $question->title, 'value' => AnswerText::of($question, $answers)], $questions),
        ];
    }

    /**
     * The two answers each person shows on the list: the main question first, then the first closed one.
     *
     * @param  list<Question>  $questions
     * @return list<string>
     */
    private static function keyQuestions(SurveyDefinition $definition, array $questions): array
    {
        $closed = array_filter($questions, fn (Question $question): bool => ! in_array($question->type, [QuestionType::ShortText, QuestionType::LongText], true));
        $keys = array_map(fn (Question $question): string => $question->key, $closed);
        $main = $definition->mainQuestion()?->key;

        return array_slice(array_values(array_unique($main === null ? $keys : [$main, ...$keys])), 0, 2);
    }
}

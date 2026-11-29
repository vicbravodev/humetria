<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Actions\RecordAudit;
use App\Modules\Organization\Contracts\Areas;
use App\Modules\Surveys\Enums\CutAttribute;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\FindingType;
use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Enums\TenureBand;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\Definition\ApplicationField;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use App\Modules\Surveys\Support\Results\ApplicationAnswers;
use App\Modules\Surveys\Support\Results\ApplicationPool;
use App\Modules\Surveys\Support\Results\Finding;
use App\Modules\Surveys\Support\Results\Insights;
use App\Modules\Surveys\Support\Results\MainIndicator;
use App\Modules\Surveys\Support\Results\PriorityMatrix;
use App\Modules\Surveys\Support\Results\QuestionResult;
use App\Modules\Surveys\Support\Results\ResultsBuilder;
use App\Modules\Surveys\Support\Results\Scope;
use App\Modules\Surveys\Support\Results\Thresholds;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * What the results page of an application sends to the browser: only what the reading layer may show (ResultsBuilder,
 * Insights, PriorityMatrix, MainIndicator), with the names of the groups and the questions it speaks of, never an answer.
 * An application without results yet (an anonymous one before it closes) sends nothing of its responses, and none is read.
 */
final readonly class ResultsPage
{
    public function __construct(private Areas $areas, private WorkCenters $centers, private RecordAudit $audit) {}

    /** @return array<string, mixed> */
    public function application(Survey $survey, Application $application, ?CutAttribute $cut, bool $manages): array
    {
        $definition = SurveyDefinition::fromArray($application->version()->firstOrFail()->definition, $survey->mode);
        $cuts = $survey->mode === SurveyMode::Anonymous && $application->entry === EntryChannel::Roster;
        $cut = $cuts ? $cut : null;
        $available = ApplicationAnswers::hasResults($application, $survey->mode);
        $minGroup = $survey->mode === SurveyMode::Anonymous ? $application->min_group ?? 1 : 1;
        if ($available) {
            // Who looked, and at which cut: never an answer.
            Log::info('surveys.results_viewed', ['survey_id' => $survey->id, 'application_id' => $application->id, 'scope' => 'application', 'cut' => $cut?->value]);
            $this->audit->handle('surveys.results_viewed', $application, ['survey_id' => $survey->id, 'scope' => 'application', 'cut' => $cut?->value]);
        }

        return [
            'survey' => ['id' => $survey->id, 'name' => $survey->name, 'mode' => $survey->mode->value],
            'scope' => ['kind' => 'application', 'application' => self::describe($application, $definition)],
            'available' => $available,
            'minGroup' => $minGroup,
            'minGroupWarning' => $survey->mode === SurveyMode::Anonymous && $minGroup === 1,
            'floors' => self::floors(),
            'cuts' => $cuts,
            'cut' => $cut?->value,
            'can' => ['respondents' => $survey->mode === SurveyMode::Identified, 'manage' => $manages],
            'mainKey' => $definition->mainQuestion()?->key,
            'builderVersionId' => $manages ? $survey->versions()->orderByDesc('number')->value('id') : null,
            ...($available ? $this->read($survey, $application, $definition, $cut, $minGroup) : self::nothing()),
        ];
    }

    /**
     * What a survey says summed over its applications with one value of a field («Instructor = Laura Pérez»), following its
     * last launched version; with the main indicator application by application. Until a field of that version and a value
     * are chosen nothing is summed, and no response is read.
     *
     * @return array<string, mixed>
     */
    public function pool(Survey $survey, string $fieldKey, string $value, bool $manages): array
    {
        $version = $survey->versions()->whereNotNull('frozen_at')->orderByDesc('number')->first();
        $definition = $version === null ? null : SurveyDefinition::fromArray($version->definition, $survey->mode);
        $fields = array_map(fn (ApplicationField $field): array => ['key' => $field->key, 'label' => $field->label], $definition?->fields() ?? []);
        $field = array_values(array_filter($fields, fn (array $field): bool => $field['key'] === $fieldKey))[0] ?? null;
        $pool = self::chosenPool($survey, $definition, $fieldKey, $value);
        $summed = self::summed($survey, $pool);
        $minGroup = $survey->mode === SurveyMode::Anonymous ? min([...array_map(fn (Application $application): int => $application->min_group ?? 1, $summed), PHP_INT_MAX]) : 1;
        $minGroup = $minGroup === PHP_INT_MAX ? 1 : $minGroup;
        if ($pool !== null && $summed !== []) {
            // The field summed by, never the value typed.
            Log::info('surveys.results_viewed', ['survey_id' => $survey->id, 'scope' => 'pool', 'field' => $fieldKey]);
            $this->audit->handle('surveys.results_viewed', $survey, ['survey_id' => $survey->id, 'scope' => 'pool', 'field' => $fieldKey]);
        }

        return [
            'survey' => ['id' => $survey->id, 'name' => $survey->name, 'mode' => $survey->mode->value],
            'scope' => [
                'kind' => 'pool',
                'field' => $field,
                'value' => $field === null ? null : ($value === '' ? null : $value),
                'fields' => $fields,
                'applications' => array_map(fn (Application $application): array => ['id' => $application->id, 'name' => $application->name], $summed),
            ],
            'available' => $pool !== null && $summed !== [],
            'minGroup' => $minGroup,
            'minGroupWarning' => $survey->mode === SurveyMode::Anonymous && $summed !== [] && $minGroup === 1,
            'floors' => self::floors(),
            'cuts' => false,
            'cut' => null,
            'mainKey' => $definition?->mainQuestion()?->key,
            'can' => ['respondents' => false, 'manage' => $manages],
            'builderVersionId' => $manages ? $survey->versions()->orderByDesc('number')->value('id') : null,
            ...($pool !== null && $definition !== null && $summed !== [] ? self::readPool($survey, $pool, $definition, $summed, $minGroup) : self::nothing()),
        ];
    }

    /**
     * The applications of the survey with one value of a field of its last launched version (`$definition`): null until a
     * field of that version and a value are chosen.
     */
    public static function chosenPool(Survey $survey, ?SurveyDefinition $definition, string $fieldKey, string $value): ?ApplicationPool
    {
        $known = array_filter($definition?->fields() ?? [], fn (ApplicationField $field): bool => $field->key === $fieldKey) !== [];

        return $known && $value !== '' ? ApplicationPool::byField($survey, $fieldKey, $value) : null;
    }

    /** @return list<Application> the applications of the pool with results: the ones summed */
    public static function summed(Survey $survey, ?ApplicationPool $pool): array
    {
        return array_values(array_filter($pool->applications ?? [], fn (Application $application): bool => ApplicationAnswers::hasResults($application, $survey->mode)));
    }

    /** How many texts of a question go in one page. */
    private const int TEXTS_PER_PAGE = 10; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * The texts of an open question of the application, ten at a time, in alphabetical order and never in the one they
     * arrived: only the text. None (a 404) for a question that is not an open one of its version, an application without
     * results yet or texts under their floor; nothing is read of those. Each page read is audited, with the question only.
     *
     * @return LengthAwarePaginator<int, array{body: string}>
     */
    public function texts(Survey $survey, Application $application, string $key): LengthAwarePaginator
    {
        $question = SurveyDefinition::fromArray($application->version()->firstOrFail()->definition, $survey->mode)->question($key);
        if ($question === null || ! in_array($question->type, [QuestionType::ShortText, QuestionType::LongText], true) || ! ApplicationAnswers::hasResults($application, $survey->mode)) {
            abort(404);
        }

        if ($survey->mode === SurveyMode::Identified) {
            $texts = IdentifiedResponse::query()->where('application_id', $application->id)->whereNotNull("answers->{$key}")
                ->selectRaw('answers ->> ? as body', [$key])->orderByRaw('lower(answers ->> ?)', [$key]);
        } else {
            $texts = AnonymousComment::query()->where('application_id', $application->id)->where('question_key', $key)->select('body');
            abort_unless(Thresholds::at($application->min_group ?? 1)->texts((clone $texts)->count()), 404);
            $texts->orderByRaw('lower(body)');
        }
        Log::info('surveys.texts_viewed', ['survey_id' => $survey->id, 'application_id' => $application->id, 'question' => $key]);
        $this->audit->handle('surveys.texts_viewed', $application, ['survey_id' => $survey->id, 'question' => $key]);

        return $texts->orderBy('id')->paginate(self::TEXTS_PER_PAGE)->withQueryString()
            ->through(fn (Model $text): array => ['body' => is_string($text->getAttribute('body')) ? $text->getAttribute('body') : '']);
    }

    /** @return array<string, mixed> */
    private function read(Survey $survey, Application $application, SurveyDefinition $definition, ?CutAttribute $cut, int $minGroup): array
    {
        $questions = ResultsBuilder::forApplication($application, $cut);
        $invited = $cut === null ? [] : self::invitedGroups($application, $cut);
        $restInvited = $cut !== null && self::restInvited($application, $cut);
        $names = $cut === null ? [] : $this->groupNames($cut, array_values(array_unique([...self::groupIds($questions), ...$invited])));
        $previous = MainIndicator::previous($application);

        return [
            'summary' => [
                'participation' => self::participation($survey->mode, $application),
                'main' => self::main(MainIndicator::for($application, $previous), $definition),
                'favorable' => self::favorable(Scope::application($application)?->averageFavorable(), $previous === null ? null : Scope::application($previous)?->averageFavorable()),
                'comments' => self::comments($questions, $survey->mode, $minGroup),
            ],
            'previous' => $previous?->name,
            'findings' => array_map(fn (Finding $finding): array => self::finding($finding, $definition, $names), Insights::for($application, $cut)),
            'matrix' => self::matrix(PriorityMatrix::for($application), $definition),
            'questions' => array_map(fn (QuestionResult $result): array => self::question($result, $names, $invited, $restInvited), $questions),
            'trend' => null,
        ];
    }

    /**
     * @param  list<Application>  $summed  the applications of the pool with results
     * @return array<string, mixed>
     */
    private static function readPool(Survey $survey, ApplicationPool $pool, SurveyDefinition $definition, array $summed, int $minGroup): array
    {
        $questions = ResultsBuilder::forPool($pool);
        $scope = Scope::pool($pool);
        $entered = [];
        foreach ($definition->questions() as $question) {
            $entered[$question->key] = ['entered' => $scope?->entered($question) ?? 0, 'of' => count($summed)];
        }
        // Whom it expected only when every application summed says: «65 de 30» would add answers nobody expected.
        $participation = ['answered' => 0, 'expected' => 0];
        foreach ($summed as $application) {
            $one = self::participation($survey->mode, $application);
            $participation = ['answered' => $participation['answered'] + $one['answered'], 'expected' => $participation['expected'] === null || $one['expected'] === null ? null : $participation['expected'] + $one['expected']];
        }

        return [
            'summary' => [
                'participation' => $participation,
                'main' => self::main(MainIndicator::forPool($pool), $definition),
                'favorable' => self::favorable($scope?->averageFavorable(), null),
                'comments' => self::comments($questions, $survey->mode, $minGroup),
            ],
            'previous' => null,
            'findings' => array_map(fn (Finding $finding): array => self::finding($finding, $definition, []), Insights::forPool($pool)),
            'matrix' => self::matrix(PriorityMatrix::for($pool), $definition),
            'questions' => array_map(fn (QuestionResult $result): array => [...self::question($result, []), 'applications' => $entered[$result->key] ?? null], $questions),
            'trend' => self::trend($survey, $definition, $summed),
        ];
    }

    /**
     * The main indicator in each application of the sum alone, in the order they close; null where it is protected.
     *
     * @param  list<Application>  $summed
     * @return array<string, mixed>|null
     */
    private static function trend(Survey $survey, SurveyDefinition $definition, array $summed): ?array
    {
        $main = $definition->mainQuestion();
        if ($main === null) {
            return null;
        }
        $ids = array_map(fn (Application $application): string => $application->id, $summed);
        $points = [];
        foreach (ResultsBuilder::trend($survey, $main->key, $ids) as $point) {
            $points[] = [
                'name' => $point['name'],
                'closesOn' => CarbonImmutable::parse($point['closesOn'])->isoFormat('D [de] MMMM'),
                'value' => $point['value'] === null ? null : MainIndicator::valueOf($point['value']),
            ];
        }

        return ['type' => $main->type->value, 'goal' => $definition->goal(), 'points' => $points];
    }

    /** @return array<string, mixed> */
    private static function nothing(): array
    {
        return ['summary' => null, 'previous' => null, 'findings' => [], 'matrix' => null, 'questions' => [], 'trend' => null];
    }

    /** @return array{recommend: int, comments: int} */
    private static function floors(): array
    {
        return ['recommend' => config()->integer('surveys.min_recommend'), 'comments' => config()->integer('surveys.min_comments')];
    }

    /** @return array<string, mixed> */
    private static function describe(Application $application, SurveyDefinition $definition): array
    {
        $fields = [];
        foreach ($definition->fields() as $field) {
            $value = $application->field_values[$field->key] ?? null;
            if (is_string($value) && $value !== '') {
                $fields[] = ['key' => $field->key, 'label' => $field->label, 'value' => $value];
            }
        }

        return [
            'id' => $application->id,
            'name' => $application->name,
            'status' => $application->status->value,
            'entry' => $application->entry->value,
            'closesOn' => $application->closes_on->isoFormat('D [de] MMMM'),
            'fields' => $fields,
        ];
    }

    /**
     * How many answered, read from the table of the survey's mode only, against whom it expected: by roster the invitations
     * it invited (the close's cancellations included), by open link the count RH wrote.
     *
     * @return array{answered: int, expected: int|null}
     */
    private static function participation(SurveyMode $mode, Application $application): array
    {
        $answered = $mode === SurveyMode::Anonymous
            ? AnonymousResponse::query()->where('application_id', $application->id)->count()
            : IdentifiedResponse::query()->where('application_id', $application->id)->count();

        return [
            'answered' => $answered,
            'expected' => $application->entry === EntryChannel::Roster
                ? Invitation::query()->where('application_id', $application->id)->invited()->count()
                : $application->expected_count,
        ];
    }

    /** @return array<string, mixed>|null */
    private static function main(?MainIndicator $indicator, SurveyDefinition $definition): ?array
    {
        $question = $indicator === null ? null : $definition->question($indicator->questionKey);
        if ($indicator === null || $question === null) {
            return null;
        }

        return [
            'title' => $question->title,
            'type' => $question->type->value,
            'value' => $indicator->value,
            'goal' => $indicator->goal,
            'status' => $indicator->status,
            'delta' => $indicator->delta,
        ];
    }

    /** @return array{value: int, delta: int|null}|null */
    private static function favorable(?int $value, ?int $before): ?array
    {
        return $value === null ? null : ['value' => $value, 'delta' => $before === null ? null : $value - $before];
    }

    /**
     * The texts that may be read, of every open question, and from how many they are read.
     *
     * @param  list<QuestionResult>  $questions
     * @return array{count: int, floor: int}
     */
    private static function comments(array $questions, SurveyMode $mode, int $minGroup): array
    {
        return [
            'count' => array_sum(array_map(fn (QuestionResult $result): int => $result->textCount ?? 0, $questions)),
            'floor' => $mode === SurveyMode::Anonymous ? max($minGroup, config()->integer('surveys.min_comments')) : 1,
        ];
    }

    /**
     * A finding with the name of what it speaks of (the question, or the row of a matrix) and of its groups.
     *
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private static function finding(Finding $finding, SurveyDefinition $definition, array $names): array
    {
        $main = $definition->mainQuestion();
        $numbers = $finding->numbers;
        foreach (['highGroup', 'lowGroup'] as $group) {
            if (isset($numbers[$group])) {
                $numbers[$group] = $names[(string) $numbers[$group]] ?? (string) $numbers[$group];
            }
        }

        return [
            'type' => $finding->type->value,
            'impact' => $finding->impact,
            'subject' => self::subject($definition, $finding->questionKey, $finding->row),
            'index' => $main !== null && $main->key === $finding->questionKey && $main->type === QuestionType::Recommend
                && in_array($finding->type, [FindingType::Change, FindingType::Gap], true),
            'numbers' => $numbers,
        ];
    }

    /** @return array<string, mixed>|null */
    private static function matrix(?PriorityMatrix $matrix, SurveyDefinition $definition): ?array
    {
        if ($matrix === null) {
            return null;
        }

        return [
            'average' => $matrix->average,
            'medianWeight' => $matrix->medianWeight,
            'points' => array_map(fn (array $point): array => [
                'label' => self::subject($definition, $point['questionKey'], $point['row']),
                'favorable' => $point['favorable'],
                'weight' => $point['weight'],
                'quadrant' => $point['quadrant']->value,
            ], $matrix->points),
        ];
    }

    /** The name of a question, or of one row of a matrix. */
    private static function subject(SurveyDefinition $definition, string $key, ?int $row): string
    {
        $question = $definition->question($key);

        return $row === null ? $question->title ?? '' : $question->rows[$row] ?? $question->title ?? '';
    }

    /**
     * @param  array<string, string>  $names  the names of the groups of the cut, by id
     * @param  list<string>  $invited  every group the application invited under the cut: the protected ones are named from it
     * @param  bool  $restInvited  whether the application invited people with no group under the cut
     * @return array<string, mixed>
     */
    private static function question(QuestionResult $result, array $names, array $invited = [], bool $restInvited = false): array
    {
        $groups = null;
        foreach ($result->groups ?? [] as $id => $group) {
            $groups[] = ['id' => (string) $id, 'name' => $names[(string) $id] ?? null, 'result' => self::question($group, [])];
        }
        // Named from who was invited, never from who answered: the same list on every question, less the groups it shows.
        $hidden = $result->groups === null ? [] : array_values(array_filter($invited, fn (string $id): bool => ! isset($result->groups[$id])));

        return [
            'key' => $result->key,
            'type' => $result->type->value,
            'title' => $result->title,
            'wordingChanged' => $result->wordingChanged,
            'hidden' => $result->hidden,
            'base' => $result->base,
            'options' => $result->options,
            'favorable' => $result->favorable,
            'matrix' => $result->matrix,
            'recommend' => $result->recommend,
            'textCount' => $result->textCount,
            'groups' => $result->groups === null ? null : $groups ?? [],
            // Both from who was invited alone, never from who answered this question.
            'hasHiddenGroups' => $result->groups !== null && ($hidden !== [] || $restInvited),
            'applications' => null,
            'hiddenGroups' => array_map(fn (string $id): array => ['id' => $id, 'name' => $names[$id] ?? null], $hidden),
            'restHidden' => $result->groups !== null && $restInvited,
        ];
    }

    /**
     * Every group the application invited under the cut, from its standing invitations' snapshot (as participation counts
     * them): who answered never changes it, and a group whose invitations were all cancelled before the close is not one.
     *
     * @return list<string>
     */
    private static function invitedGroups(Application $application, CutAttribute $cut): array
    {
        $groups = Invitation::query()->where('application_id', $application->id)->invited()->whereNotNull($cut->column())->distinct()->orderBy($cut->column())->pluck($cut->column())->all();

        return array_values(array_map(strval(...), array_filter($groups, fn (mixed $group): bool => is_string($group) && $group !== '')));
    }

    /** Whether the application invited people with no group under the cut (a person with no center or area): never shown. */
    private static function restInvited(Application $application, CutAttribute $cut): bool
    {
        return Invitation::query()->where('application_id', $application->id)->invited()->whereNull($cut->column())->exists();
    }

    /**
     * The groups the cut shows, in any question.
     *
     * @param  list<QuestionResult>  $questions
     * @return list<string>
     */
    private static function groupIds(array $questions): array
    {
        $ids = [];
        foreach ($questions as $result) {
            foreach (array_keys($result->groups ?? []) as $id) {
                $ids[(string) $id] = (string) $id;
            }
        }

        return array_values($ids);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string> the name of each group of a cut, by the id the responses carry
     */
    public function groupNames(CutAttribute $cut, array $ids): array
    {
        $names = [];
        if ($cut === CutAttribute::Area) {
            return $ids === [] ? [] : $this->areas->names($ids);
        }
        if ($cut === CutAttribute::WorkCenter) {
            foreach ($this->centers->all() as $center) {
                $names[$center->id] = $center->name;
            }

            return $names;
        }
        foreach (TenureBand::cases() as $band) {
            $names[$band->value] = $band->label();
        }

        return $names;
    }
}

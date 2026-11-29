<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Models\User;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyShare;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\Definition\DefinitionError;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use App\Modules\Surveys\Support\Templates\HumetriaTemplates;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\GroupMinimums;
use App\Modules\Tenancy\Contracts\MemberLookup;
use App\Modules\Tenancy\Contracts\Members;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * What the pages of Encuestas send to the browser: only the surveys the person sees (SurveyAccess), with counts and states,
 * never an answer nor when one came in.
 */
final readonly class SurveyPages
{
    private const int PER_PAGE = 25; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const int OPTIONS = 20; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const array APPLICATION_TABS = ['open', 'scheduled', 'closed', 'all'];

    private const int OPEN_NOW = 4; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** How many answered an application: by roster, its invitations marked answered; by open link, the answers kept. */
    private const string ANSWERED = "case when survey_applications.entry = 'roster' then (select count(*) from survey_invitations where survey_invitations.application_id = survey_applications.id and survey_invitations.answered) else (select count(*) from survey_responses where survey_responses.application_id = survey_applications.id) + (select count(*) from survey_identified_responses where survey_identified_responses.application_id = survey_applications.id) end as answered_count";

    /** By roster, who was invited and not cancelled before the close; nothing by open link. */
    private const string INVITED = "case when survey_applications.entry = 'roster' then (select count(*) from survey_invitations where survey_invitations.application_id = survey_applications.id and (not survey_invitations.cancelled or survey_invitations.cancelled_by_close)) end as invited_count";

    public function __construct(
        private SurveyAccess $access,
        private Members $members,
        private MemberLookup $lookup,
        private CurrentTenant $tenant,
        private GroupMinimums $minimums,
    ) {}

    /**
     * The list: one tab of the surveys the person sees, 25 at a time and searched by name, the most recently active first;
     * how many each tab holds, and the templates of Humetria to start from.
     *
     * @return array<string, mixed>
     */
    public function index(User $user, string $tab, string $search): array
    {
        $base = $this->access->visibleWithManage($user);
        $names = $this->memberNames();
        $page = $this->inTab(clone $base, $tab, $user)
            ->matching(['name'], $search)
            ->withCount([
                'shares',
                'applications',
                'applications as open_count' => fn (Builder $query) => $query->where('survey_applications.status', ApplicationStatus::Open->value),
                'applications as scheduled_count' => fn (Builder $query) => $query->where('survey_applications.status', ApplicationStatus::Scheduled->value),
            ])
            ->withMax('versions', 'number')
            ->withExists(['shares as shared_with_me' => fn (Builder $query) => $query->where('survey_shares.user_id', $user->id)])
            ->selectRaw('(select survey_versions.frozen_at is null from survey_versions where survey_versions.survey_id = surveys.id order by survey_versions.number desc limit 1) as latest_draft')
            ->selectRaw('(select survey_versions.id from survey_versions where survey_versions.survey_id = surveys.id order by survey_versions.number desc limit 1) as latest_version_id')
            ->selectRaw('greatest(surveys.updated_at, (select max(survey_versions.updated_at) from survey_versions where survey_versions.survey_id = surveys.id), (select max(survey_applications.updated_at) from survey_applications where survey_applications.survey_id = surveys.id)) as last_activity')
            ->orderByDesc('last_activity')
            ->orderBy('surveys.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return [
            'surveys' => $page->through(fn (Survey $survey): array => [
                'id' => $survey->id,
                'name' => $survey->name,
                'mode' => $survey->mode->value,
                'version' => $survey->versions_max_number ?? 0,
                'versionId' => $survey->latest_version_id,
                'draft' => $survey->latest_draft === true,
                'applications' => $survey->applications_count ?? 0,
                'open' => $survey->open_count ?? 0,
                'scheduled' => $survey->scheduled_count ?? 0,
                'owner' => $survey->owner_user_id === null ? null : ($names[$survey->owner_user_id] ?? null),
                'mine' => $survey->owner_user_id === $user->id,
                'sharedWithMe' => $survey->shared_with_me === true,
                'shares' => $survey->shares_count ?? 0,
                'manageable' => $survey->manageable === true,
                'lastActivity' => self::day($survey->last_activity),
            ]),
            'filters' => ['q' => $search, 'tab' => $tab],
            'tabs' => [
                'all' => (clone $base)->count(),
                'mine' => $this->inTab(clone $base, 'mine', $user)->count(),
                'shared' => $this->inTab(clone $base, 'shared', $user)->count(),
            ],
            'templates' => self::templates(),
            'minGroup' => $this->minimums->current(),
            'openNow' => self::openNow(clone $base),
        ];
    }

    /**
     * «Abiertas ahora»: the applications taking answers of the surveys the person sees, the next to close first, four at
     * most, with how many answered (and, by roster, how many were invited). `$visible` is the query of those surveys.
     *
     * @param  Builder<Survey>  $visible
     * @return list<array<string, mixed>>
     */
    private static function openNow(Builder $visible): array
    {
        return array_values(Application::query()
            ->where('status', ApplicationStatus::Open)
            // One whose last day ended takes no answers, even before the hourly close reaches it (SurveyClock::hasClosed).
            ->where('closes_on', '>=', SurveyClock::today()->toDateString())
            ->whereIn('survey_id', $visible->select('surveys.id'))
            ->with('survey:id,name,mode')
            ->selectRaw('survey_applications.*, '.self::ANSWERED)
            ->selectRaw(self::INVITED)
            ->orderBy('closes_on')
            ->orderBy('id')
            ->limit(self::OPEN_NOW)
            ->get()
            ->map(fn (Application $application): array => [
                'id' => $application->id,
                'surveyId' => $application->survey_id,
                'name' => $application->name,
                'survey' => $application->survey->name ?? '',
                'mode' => $application->survey?->mode->value,
                'entry' => $application->entry->value,
                'answered' => $application->answered_count ?? 0,
                'invited' => $application->invited_count,
                'closesText' => $application->closes_on->isoFormat('dddd D [de] MMMM'),
            ])
            ->all());
    }

    /**
     * The detail of a survey the person sees (any other is a 404): its versions, the newest first; one state of its
     * applications, 25 at a time, with how many answered (and, by roster, how many were invited); and who sees it.
     *
     * @return array<string, mixed>
     */
    public function show(User $user, string $surveyId, string $status): array
    {
        $survey = $this->access->visibleWithManage($user)->findOrFail($surveyId);
        $versions = $survey->versions()->withCount('applications')->orderByDesc('number')->get();
        $latest = $versions->first();
        $applications = $survey->applications();
        $counts = [];
        foreach ($survey->applications()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->get() as $row) {
            $counts[is_string($row->status ?? null) ? $row->status : ''] = is_numeric($row->total ?? null) ? (int) $row->total : 0;
        }
        $page = (in_array($status, self::APPLICATION_TABS, true) && $status !== 'all' ? $applications->where('status', $status) : $applications)
            ->with('version:id,definition')
            ->selectRaw('survey_applications.*, '.self::ANSWERED)
            ->selectRaw(self::INVITED)
            ->orderByDesc('opens_on')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return [
            'survey' => [
                'id' => $survey->id,
                'name' => $survey->name,
                'mode' => $survey->mode->value,
                'modeLocked' => $survey->isModeLocked(),
                'fields' => $latest === null ? [] : array_map(fn (array $field): string => $field['label'], self::fields($latest->definition)),
            ],
            'versions' => $versions->map(fn (SurveyVersion $version): array => [
                'id' => $version->id,
                'number' => $version->number,
                'frozen' => $version->isFrozen(),
                'frozenOn' => $version->frozen_at === null ? null : self::day($version->frozen_at->toIso8601String()),
                'questions' => self::questionCount($version->definition),
                'applications' => $version->applications_count ?? 0,
            ])->all(),
            'applications' => $page->through(fn (Application $application): array => [
                'id' => $application->id,
                'name' => $application->name,
                'status' => $application->status->value,
                'entry' => $application->entry->value,
                'dates' => self::span($application->opens_on, $application->closes_on),
                'fields' => self::fieldValues($application),
                'answered' => $application->answered_count ?? 0,
                'invited' => $application->invited_count,
            ]),
            'applicationTabs' => [
                'open' => $counts[ApplicationStatus::Open->value] ?? 0,
                'scheduled' => $counts[ApplicationStatus::Scheduled->value] ?? 0,
                'closed' => $counts[ApplicationStatus::Closed->value] ?? 0,
                'all' => array_sum($counts),
            ],
            'filters' => ['status' => in_array($status, self::APPLICATION_TABS, true) ? $status : 'all'],
            'people' => $this->people($survey),
            'can' => ['manage' => $survey->manageable === true],
        ];
    }

    /**
     * A version of a survey the person sees (any other, or a version of another survey, is a 404), for the builder: its
     * definition as kept, the types of question its mode allows, whether it is the latest and whether the person manages
     * the survey (a frozen version, or one of a survey the person only sees, is read and not edited).
     *
     * @return array<string, mixed>
     */
    public function builder(User $user, string $surveyId, string $versionId): array
    {
        $survey = $this->access->visibleWithManage($user)->findOrFail($surveyId);
        $version = $survey->versions()->findOrFail($versionId);

        return [
            'survey' => ['id' => $survey->id, 'name' => $survey->name, 'mode' => $survey->mode->value, 'modeLocked' => $survey->isModeLocked()],
            'version' => [
                'id' => $version->id,
                'number' => $version->number,
                'frozen' => $version->isFrozen(),
                'frozenOn' => $version->frozen_at === null ? null : self::day($version->frozen_at->toIso8601String()),
                'latest' => ! $survey->versions()->where('number', '>', $version->number)->exists(),
                'definition' => self::withDefaults($version->definition, $survey->mode),
            ],
            'allowedTypes' => array_values(array_map(
                fn (QuestionType $type): string => $type->value,
                array_filter(QuestionType::cases(), fn (QuestionType $type): bool => $type->allowedIn($survey->mode)),
            )),
            'can' => ['manage' => $survey->manageable === true],
        ];
    }

    /**
     * Whom the survey can be shared with, for the search of the dialog: the members who can view surveys, but not its
     * creator nor whoever has it already, found by the words typed (case and accents aside), 20 at most, by name.
     *
     * @return list<array{value: string, label: string}>
     */
    public function shareOptions(Survey $survey, string $search): array
    {
        $taken = [$survey->owner_user_id, ...$survey->shares()->pluck('user_id')->all()];
        $words = preg_split('/\s+/u', Str::lower(Str::ascii(trim($search))), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $options = [];
        foreach ($this->members->holding('view-surveys') as $member) {
            $name = Str::lower(Str::ascii($member->name));
            if (! in_array($member->userId, $taken, true) && array_all($words, fn (string $word): bool => str_contains($name, $word))) {
                $options[] = ['value' => (string) $member->userId, 'label' => $member->name];
            }
        }
        usort($options, fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        return array_slice($options, 0, self::OPTIONS);
    }

    /**
     * Who the survey is shared with, after the member who made it: each with whether they manage it (manage-surveys).
     *
     * @return list<array{id: int, name: string, creator: bool, manages: bool}>
     */
    private function people(Survey $survey): array
    {
        $names = $this->memberNames();
        $shared = [];
        foreach ($survey->shares()->get(['user_id']) as $share) {
            if (isset($names[$share->user_id]) && $share->user_id !== $survey->owner_user_id) {
                $shared[$share->user_id] = $names[$share->user_id];
            }
        }
        asort($shared);
        $ids = array_keys($shared);
        if ($survey->owner_user_id !== null && isset($names[$survey->owner_user_id])) {
            array_unshift($ids, $survey->owner_user_id);
        }
        $permissions = $this->lookup->permissionsOfMany($this->tenant->id(), $ids);
        $people = [];
        foreach ($ids as $id) {
            $people[] = ['id' => $id, 'name' => $names[$id] ?? '', 'creator' => $id === $survey->owner_user_id, 'manages' => in_array('manage-surveys', $permissions[$id] ?? [], true)];
        }

        return $people;
    }

    /**
     * @param  array<array-key, mixed>  $definition
     * @return list<array{key: string, label: string}>
     */
    private static function fields(array $definition): array
    {
        $fields = [];
        foreach (is_array($definition['fields'] ?? null) ? $definition['fields'] : [] as $field) {
            if (is_array($field) && is_string($field['key'] ?? null) && is_string($field['label'] ?? null)) {
                $fields[] = ['key' => $field['key'], 'label' => $field['label']];
            }
        }

        return $fields;
    }

    /** The values of the fields of an application, by the label of its version: «Instructor: Laura Pérez · Curso: …». */
    private static function fieldValues(Application $application): string
    {
        $values = $application->field_values;
        $parts = [];
        foreach (self::fields($application->version->definition ?? []) as $field) {
            $value = $values[$field['key']] ?? null;
            if (is_string($value) && $value !== '') {
                $parts[] = "{$field['label']}: {$value}";
            }
        }

        return implode(' · ', $parts);
    }

    /**
     * The days of an application: «3 al 5 de diciembre», «28 de noviembre al 2 de diciembre» across months, or «3 de
     * diciembre» for one day.
     */
    public static function span(CarbonImmutable $opensOn, CarbonImmutable $closesOn): string
    {
        if ($opensOn->isSameDay($closesOn)) {
            return $closesOn->isoFormat('D [de] MMMM');
        }
        $from = $opensOn->isSameMonth($closesOn) ? $opensOn->isoFormat('D') : $opensOn->isoFormat('D [de] MMMM');

        return $from.' al '.$closesOn->isoFormat('D [de] MMMM');
    }

    /**
     * @param  Builder<Survey>  $query
     * @return Builder<Survey>
     */
    private function inTab(Builder $query, string $tab, User $user): Builder
    {
        return match ($tab) {
            'mine' => $query->where('surveys.owner_user_id', $user->id),
            'shared' => $query->where(fn (Builder $other) => $other->whereNull('surveys.owner_user_id')->orWhere('surveys.owner_user_id', '<>', $user->id))
                ->whereIn('surveys.id', SurveyShare::query()->select('survey_id')->where('user_id', $user->id)),
            default => $query,
        };
    }

    /** @return array<int, string> the name of each member of the company, by user id */
    private function memberNames(): array
    {
        $names = [];
        foreach ($this->members->all() as $member) {
            $names[$member->userId] = $member->name;
        }

        return $names;
    }

    /** @return list<array{key: string, name: string, mode: string, questions: int}> */
    private static function templates(): array
    {
        $templates = [];
        foreach (HumetriaTemplates::all() as $key => $template) {
            $templates[] = ['key' => $key, 'name' => $template['name'], 'mode' => $template['mode']->value, 'questions' => self::questionCount($template['definition'])];
        }

        return $templates;
    }

    /**
     * The definition with every key written out, as the builder edits it: one saved before a key existed gets its default,
     * and a blank draft (which does not hold yet) only the main question and goal it lacks.
     *
     * @param  array<array-key, mixed>  $definition
     * @return array<array-key, mixed>
     */
    private static function withDefaults(array $definition, SurveyMode $mode): array
    {
        try {
            return SurveyDefinition::fromArray($definition, $mode)->toArray();
        } catch (DefinitionError) {
            return $definition + ['mainQuestionKey' => null, 'goal' => null];
        }
    }

    /** @param  array<array-key, mixed>  $definition */
    private static function questionCount(array $definition): int
    {
        $count = 0;
        foreach (is_array($definition['sections'] ?? null) ? $definition['sections'] : [] as $section) {
            foreach (is_array($section) && is_array($section['questions'] ?? null) ? $section['questions'] : [] as $question) {
                $count += is_array($question) && ($question['type'] ?? null) !== 'info' ? 1 : 0;
            }
        }

        return $count;
    }

    /** The day of a moment as RH reads it, in Mexico's time: «26 de noviembre». */
    private static function day(?string $moment): ?string
    {
        return $moment === null ? null : CarbonImmutable::parse($moment)->setTimezone(config()->string('app.display_timezone'))->isoFormat('D [de] MMMM');
    }
}

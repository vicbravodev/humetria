<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Http\Impersonation;
use App\Models\User;
use App\Modules\Messaging\Contracts\DeliverySummary;
use App\Modules\Messaging\Data\ChannelDeliveryTally;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Organization\Contracts\Areas;
use App\Modules\Sso\Contracts\SsoSession;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\Results\ApplicationAnswers;
use App\Modules\Tenancy\Contracts\GroupMinimums;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Support\SmallCells;
use Illuminate\Support\Facades\Crypt;

/**
 * What the pages of one application send to the browser: the form of a new one and the page of one already made. Counts
 * and states, never an answer, nor who answered, nor when.
 */
final readonly class ApplicationPages
{
    public function __construct(private Impersonation $impersonation, private GroupMinimums $minimums, private SurveyAccess $access, private DeliverySummary $deliveries, private WorkCenters $workCenters, private Areas $areas, private SsoSession $sso) {}

    /**
     * The form of a new application of a survey the person manages: the fields of its latest version (the one it applies),
     * which of them are required, the first day it may open and the minimums an anonymous one will keep.
     *
     * @return array<string, mixed>
     */
    public function create(Survey $survey): array
    {
        return $this->form($survey, $survey->versions()->orderByDesc('number')->firstOrFail());
    }

    /**
     * @return array<string, mixed>
     */
    private function form(Survey $survey, SurveyVersion $version): array
    {
        return [
            'survey' => ['id' => $survey->id, 'name' => $survey->name, 'mode' => $survey->mode->value],
            'version' => $version->number,
            'fields' => self::fields($version->definition),
            'today' => SurveyClock::today()->toDateString(),
            'minGroup' => $this->minimums->current(),
            'minRecommend' => config()->integer('surveys.min_recommend'),
            'minComments' => config()->integer('surveys.min_comments'),
        ];
    }

    /**
     * The form of a new application filled in with what a draft of `$survey` keeps; one that launched (or of another
     * survey) is a 404. Its work centers and areas come with their names, to show them chosen.
     *
     * @return array<string, mixed>
     */
    public function edit(Survey $survey, string $applicationId): array
    {
        $draft = $survey->applications()->where('status', ApplicationStatus::Draft)->with('version:id,number,definition')->findOrFail($applicationId);
        $version = $draft->version ?? abort(404);
        $centerNames = [];
        foreach ($this->workCenters->all() as $center) {
            $centerNames[$center->id] = $center->name;
        }
        $areaNames = $this->areas->names(self::ids($draft->audience, 'area_ids'));

        return [
            ...$this->form($survey, $version),
            'draft' => [
                'id' => $draft->id,
                'name' => $draft->name,
                'expected' => $draft->expected_count,
                'opensOn' => $draft->opens_on->toDateString(),
                'closesOn' => $draft->closes_on->toDateString(),
                'entry' => $draft->entry->value,
                'values' => $draft->field_values,
                // A center or an area the company no longer has is left out: it would only show as an empty chip.
                'centers' => self::named(self::ids($draft->audience, 'work_center_ids'), $centerNames),
                'areas' => self::named(self::ids($draft->audience, 'area_ids'), $areaNames),
            ],
        ];
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, string>  $names
     * @return list<array{value: string, label: string}>
     */
    private static function named(array $ids, array $names): array
    {
        return array_values(array_map(fn (string $id): array => ['value' => $id, 'label' => $names[$id]], array_filter($ids, fn (string $id): bool => isset($names[$id]))));
    }

    /**
     * @param  array<array-key, mixed>  $audience
     * @return list<string>
     */
    private static function ids(array $audience, string $key): array
    {
        $ids = $audience[$key] ?? [];

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }

    /**
     * The page of an application of a survey the person sees (any other, or one of another survey, is a 404): how many
     * answered (by roster, against who was invited), the day it is on, its open link and QR once launched, and what whoever
     * manages it may do now. Never who answered, nor when. `$tenant` is the company of the route, for the address of the QR.
     *
     * @return array<string, mixed>
     */
    public function show(User $user, mixed $tenant, string $surveyId, string $applicationId): array
    {
        $survey = $this->access->visibleWithManage($user)->findOrFail($surveyId);
        $application = $survey->applications()->with('version:id,number,definition')->findOrFail($applicationId);
        $manage = $survey->manageable === true;
        $roster = $application->entry === EntryChannel::Roster;
        $running = in_array($application->status, [ApplicationStatus::Scheduled, ApplicationStatus::Open], true) && ! SurveyClock::hasClosed($application->closes_on);
        $open = $application->status === ApplicationStatus::Open && $running;
        $participation = $this->participation($application);
        $launched = $application->public_token_encrypted !== null && ! $roster && $application->status !== ApplicationStatus::Draft;
        $kiosk = $manage && $launched && ! $this->impersonation->isActive() && ApplicationAvailability::reason($application) === null;
        $ssoSession = $this->sso->signedIn($user->id);

        return [
            'survey' => ['id' => $survey->id, 'name' => $survey->name, 'mode' => $survey->mode->value],
            'application' => [
                'id' => $application->id,
                'name' => $application->name,
                'entry' => $application->entry->value,
                'status' => $application->status->value,
                'version' => $application->version->number ?? 0,
                'dates' => SurveyPages::span($application->opens_on, $application->closes_on),
                'closesOn' => $application->closes_on->toDateString(),
                'closesText' => $application->closes_on->isoFormat('dddd D [de] MMMM'),
                'fields' => self::fieldValues($application),
                'minGroup' => $application->min_group ?? $this->minimums->current(),
                'expected' => $application->expected_count,
            ],
            'participation' => $participation,
            'time' => $open ? self::time($application) : null,
            'openUrl' => $launched ? route('surveys.open.show', Crypt::decryptString($application->public_token_encrypted ?? '')) : null,
            'qrUrl' => $launched ? route('tenant.surveys.applications.qr', [$tenant, $survey->id, $application->id]) : null,
            // Modo tableta, for whoever manages an open link while it takes answers (StartKiosk asks again, with the module);
            // never while a staff member works as the owner, whose session it would end (StartKioskRequest refuses it).
            // Nor from a session that came in by single sign-on (StartKioskRequest refuses it too): the page says why instead.
            'kioskUrl' => $kiosk && ! $ssoSession ? route('tenant.surveys.applications.kiosk', [$tenant, $survey->id, $application->id]) : null,
            'kioskNeedsPassword' => $kiosk && $ssoSession,
            'resultsReadable' => ApplicationAnswers::hasResults($application, $survey->mode),
            'can' => [
                'manage' => $manage,
                'launch' => $manage && $application->status === ApplicationStatus::Draft,
                'extend' => $manage && $running,
                'close' => $manage && $running,
                'remind' => $manage && $roster && $open && ! self::remindedToday($application) && $participation['answered'] < ($participation['invited'] ?? 0),
            ],
        ];
    }

    /**
     * How many answered: by roster, the invitations marked answered against those invited (not cancelled before the close); by open link, the answers
     * kept (anonymous or named). By roster once launched, also how its messages went and who answered by channel. Counts
     * only, under the minimum the application froze.
     *
     * @return array{answered: int, invited: int|null, reach: array<string, mixed>|null}
     */
    private function participation(Application $application): array
    {
        if ($application->entry === EntryChannel::Roster) {
            $counts = Invitation::query()->toBase()->where('application_id', $application->id)->selectRaw('count(*) filter (where answered) as answered, count(*) filter (where not cancelled or cancelled_by_close) as invited')->first();

            return [
                'answered' => self::int($counts->answered ?? 0),
                'invited' => self::int($counts->invited ?? 0),
                'reach' => $application->min_group === null ? null : $this->reach($application, $application->min_group),
            ];
        }

        return ['answered' => AnonymousResponse::query()->where('application_id', $application->id)->count() + IdentifiedResponse::query()->where('application_id', $application->id)->count(), 'invited' => null, 'reach' => null];
    }

    /**
     * How the messages of a roster went, by channel (Messaging), and who answered by the channel of their invitation: the
     * whole cross hidden when any cell is under the minimum.
     *
     * @return array{channels: list<array<string, mixed>>, answeredByChannel: list<array{channel: string, answered: int, unanswered: int}>|null, minGroup: int}
     */
    private function reach(Application $application, int $minimum): array
    {
        $cells = [];
        foreach (Invitation::query()->toBase()->where('application_id', $application->id)->whereNotNull('invited_via')->groupBy('invited_via')->selectRaw('invited_via, count(*) filter (where answered) as answered, count(*) filter (where not answered) as unanswered')->get() as $row) {
            if (is_string($row->invited_via)) {
                $cells[$row->invited_via] = ['answered' => self::int($row->answered), 'unanswered' => self::int($row->unanswered)];
            }
        }

        return [
            'channels' => array_map(fn (ChannelDeliveryTally $tally): array => $tally->toArray(), $this->deliveries->forSource(InvitationReference::SURVEY_APPLICATION, $application->id, $minimum)),
            'answeredByChannel' => SmallCells::answeredByChannel($cells, $minimum),
            'minGroup' => $minimum,
        ];
    }

    /**
     * The day an open application is on, of how many, and how many are left counting today, by the calendar of Mexico.
     *
     * @return array{day: int, days: int, left: int}
     */
    private static function time(Application $application): array
    {
        $days = (int) $application->opens_on->diffInDays($application->closes_on) + 1;
        $day = min($days, max(1, (int) $application->opens_on->diffInDays(SurveyClock::today()) + 1));

        return ['day' => $day, 'days' => $days, 'left' => $days - $day + 1];
    }

    private static function remindedToday(Application $application): bool
    {
        return $application->reminded_on !== null && $application->reminded_on->equalTo(SurveyClock::today());
    }

    /**
     * The fields of the application that have a value, by the label of its version.
     *
     * @return list<array{label: string, value: string}>
     */
    private static function fieldValues(Application $application): array
    {
        $values = $application->field_values;
        $shown = [];
        foreach (self::fields($application->version->definition ?? []) as $field) {
            $value = $values[$field['key']] ?? null;
            if (is_string($value) && $value !== '') {
                $shown[] = ['label' => $field['label'], 'value' => $value];
            }
        }

        return $shown;
    }

    private static function int(mixed $value): int
    {
        return is_int($value) ? $value : 0;
    }

    /**
     * @param  array<array-key, mixed>  $definition
     * @return list<array{key: string, label: string, required: bool}>
     */
    private static function fields(array $definition): array
    {
        $fields = [];
        foreach (is_array($definition['fields'] ?? null) ? $definition['fields'] : [] as $field) {
            if (is_array($field) && is_string($field['key'] ?? null) && is_string($field['label'] ?? null)) {
                $fields[] = ['key' => $field['key'], 'label' => $field['label'], 'required' => ($field['required'] ?? false) === true];
            }
        }

        return $fields;
    }
}

<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;

/*
 * The custom surveys story's groups: DemoStoriesTest includes this file inside its one test, on the prepared demo, so `$this`
 * is that test.
 */
return [
    'grants custom surveys and tells a closed anonymous survey' => function (): void {
        // In no plan: the demo gets it granted on every prepare, as the console grants it.
        expect(resolve(CompanyModules::class)->enabled(Tenant::query()->where('is_demo', true)->sole()->id, 'custom_surveys'))->toBeTrue();

        $closed = Application::query()->where('status', ApplicationStatus::Closed)
            ->whereIn('survey_id', Survey::query()->where('mode', SurveyMode::Anonymous)->select('id'))->sole();
        $questions = array_merge(...array_column(SurveyVersion::query()->findOrFail($closed->version_id)->definition['sections'], 'questions'));
        $types = array_column($questions, 'type');
        $recommend = array_column($questions, 'key', 'type')[QuestionType::Recommend->value];
        $responses = AnonymousResponse::query()->where('application_id', $closed->id)->get();

        // Over every minimum: 40 answers or more, texts from 10, the recommendation from 30; of several kinds of question.
        expect($responses->count())->toBeGreaterThanOrEqual(40)
            ->and(AnonymousComment::query()->where('application_id', $closed->id)->count())->toBeGreaterThanOrEqual(10)
            ->and($responses->filter(fn (AnonymousResponse $response): bool => isset($response->answers[$recommend]))->count())->toBeGreaterThanOrEqual(30)
            ->and(count(array_unique($types)))->toBeGreaterThanOrEqual(4);
    },

    'tells an identified survey and an open application' => function (): void {
        $identified = Survey::query()->where('mode', SurveyMode::Identified)->sole();
        $open = Application::query()->where('status', ApplicationStatus::Open)->sole();

        expect(IdentifiedResponse::query()->whereIn('application_id', Application::query()->where('survey_id', $identified->id)->select('id'))->count())->toBeGreaterThan(0)
            ->and($open->closes_on->isFuture())->toBeTrue()
            ->and(AnonymousResponse::query()->where('application_id', $open->id)->count())->toBeGreaterThan(0);
    },
];

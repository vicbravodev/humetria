<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/*
 * What someone answers by an open link, writes in it or calls themselves never reaches a log, the audit trail, another table
 * or the page that thanks them (as tests/Feature/Engagement/ResponseLogPrivacyTest.php does for climate and pulse).
 */

const PRIVATE_LINK = 'Pv4Lk8Nq2Wz6Xc1Bm9Rt3Yd7Hf5Js0Ga2Ue4IoQa';

const PRIVATE_TEXT = 'ZZ-texto-privado-57';

const PRIVATE_NAME = 'ZZ-Nombre Privado';

function privateApplication(SurveyMode $mode): Application
{
    $tenant = surveysCompany();
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'mode' => $mode, 'mode_locked_at' => now()]);
    $version = SurveyVersion::factory()->frozen()->create([
        'tenant_id' => $tenant->id,
        'survey_id' => $survey->id,
        'definition' => validSurveyDefinition($mode === SurveyMode::Anonymous ? 'anonymous-training' : 'identified-every-extra'),
    ]);

    return Application::factory()->open()->create([
        'tenant_id' => $tenant->id,
        'survey_id' => $survey->id,
        'version_id' => $version->id,
        'entry' => EntryChannel::OpenLink,
        'opens_on' => '2027-03-01',
        'closes_on' => '2027-03-08',
        'public_token_hash' => hash('sha256', PRIVATE_LINK),
    ]);
}

/** Every value of the tables but `$except`, as JSON. */
function surveysTablesBut(array $except): string
{
    $rows = '';
    foreach (DB::select("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'") as $table) {
        if (! in_array($table->table_name, $except, true)) {
            $rows .= json_encode(DB::table($table->table_name)->get(), JSON_THROW_ON_ERROR | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }
    }

    return $rows;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
    $this->logPath = storage_path('logs/surveys-privacy-test.log');
    File::delete($this->logPath);
    config(['logging.default' => 'single', 'logging.channels.single.path' => $this->logPath]);
    Log::forgetChannel('single');
    Log::forgetChannel('stack');
    $this->heard = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event): void {
        $this->heard[] = $event->message.json_encode($event->context, JSON_PARTIAL_OUTPUT_ON_ERROR);
    });
});

afterEach(function (): void {
    File::delete($this->logPath);
});

it('writes no answer and no text to any log or the audit trail, keeps the text only in its own table and thanks with none of it', function (): void {
    privateApplication(SurveyMode::Anonymous);

    $this->get(route('surveys.open.show', PRIVATE_LINK))->assertOk();
    $thanks = $this->postJson(route('surveys.open.submit', PRIVATE_LINK), ['answers' => ['q_complete' => 'no', 'q_format01' => 'Mixto', 'q_long0001' => PRIVATE_TEXT]])->assertOk();

    $logs = implode("\n", $this->heard).File::get($this->logPath);
    expect($logs)->toContain('surveys.response_submitted')
        ->not->toContain(PRIVATE_TEXT)->not->toContain('Mixto')->not->toContain('q_format01')
        ->and(json_encode(DB::table('audit_entries')->get(), JSON_THROW_ON_ERROR))->not->toContain(PRIVATE_TEXT)->not->toContain('Mixto')
        ->and(surveysTablesBut(['survey_comments']))->not->toContain(PRIVATE_TEXT)
        ->and(AnonymousComment::query()->withoutGlobalScopes()->sole()->body)->toBe(PRIVATE_TEXT)
        ->and($thanks->getContent())->not->toContain(PRIVATE_TEXT)->not->toContain('Mixto');
});

it('keeps the written name only beside its answers, never in a log', function (): void {
    privateApplication(SurveyMode::Identified);

    $this->postJson(route('surveys.open.submit', PRIVATE_LINK), ['answers' => ['q_number01' => 7, 'q_other001' => 'Ventas'], 'respondent_name' => PRIVATE_NAME])->assertOk();

    expect(implode("\n", $this->heard).File::get($this->logPath))->not->toContain(PRIVATE_NAME)->not->toContain('Ventas')
        ->and(surveysTablesBut(['survey_identified_responses']))->not->toContain(PRIVATE_NAME);
});

it('does not dump the text when saving it fails', function (): void {
    privateApplication(SurveyMode::Anonymous);
    // A failing insert of the text: the failed query's message would quote its bindings.
    AnonymousComment::creating(fn (AnonymousComment $comment) => DB::select('select * from missing_table where body = ?', [$comment->body]));

    $this->postJson(route('surveys.open.submit', PRIVATE_LINK), ['answers' => ['q_complete' => 'no', 'q_format01' => 'Mixto', 'q_long0001' => PRIVATE_TEXT]])->assertServerError();

    expect(File::get($this->logPath))->toContain('database.query_failed')->not->toContain(PRIVATE_TEXT)
        ->and(implode("\n", $this->heard))->not->toContain(PRIVATE_TEXT);
});

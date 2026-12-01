<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Recruitment\Actions\AnswerDataRequest;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\ExportCandidateData;
use App\Modules\Recruitment\Actions\FileDataRequest;
use App\Modules\Recruitment\Contracts\RecruitmentStanding;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\QuestionType;
use App\Modules\Recruitment\Enums\Recommendation;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Jobs\SendDataRequestAnswer;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyQuestion;
use App\Modules\Recruitment\Notifications\DataRequestAnswered;
use App\Modules\Recruitment\Support\CandidateArchive;
use App\Modules\Recruitment\Support\DataDownloadLinks;
use App\Modules\Recruitment\Support\PrivacyPage;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

mutates(AnswerDataRequest::class, ExportCandidateData::class, CandidateArchive::class, PrivacyPage::class, DataDownloadLinks::class, App\Modules\Recruitment\Actions\RecordDataRequestDelivery::class, App\Modules\Recruitment\Actions\ResendDataRequestAnswer::class, SendDataRequestAnswer::class, App\Modules\Recruitment\Jobs\DataRequestReceived::class);

// «Privacidad» (design §6.9, board Privacidad): the ARCO requests of the candidates with the 20 natural days the law gives,
// the first due on top; answering one emails the person, with a copy of their data when they asked for it. The copy is a
// ZIP with datos.json and their files, and every copy goes to the bitácora. The blocked show only as how many and when
// they are erased, never who.

beforeEach(function (): void {
    // 18:00 in UTC is 12:00 in Mexico City.
    $this->travelTo('2026-11-27 18:00:00');
    Notification::fake();
    Storage::fake(config()->string('filesystems.recruitment_files'));
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->vacancy = Vacancy::factory()->open()->create(['tenant_id' => $this->a->id, 'title' => 'Técnico electricista']);
    $this->itzel = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Itzel Garza Ochoa', 'email' => 'i.garza@correo.mx', 'mobile' => '+528112345678']);
});

/** The entries of a ZIP, by name. @return array<string, string> */
function arcoEntries(string $bytes): array
{
    $path = tempnam(sys_get_temp_dir(), 'arco') ?: throw new RuntimeException('No temporary file.');
    file_put_contents($path, $bytes);
    $zip = new ZipArchive;
    $zip->open($path);
    $entries = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $entries[$name] = (string) $zip->getFromIndex($i);
    }

    $zip->close();
    unlink($path);

    return $entries;
}

/** Everything a person leaves in a process: answers, two CVs and an attachment, an interview with its scorecard, the AI's reading, an offer. */
function arcoProcess(object $test): Application
{
    $disk = Storage::disk(config()->string('filesystems.recruitment_files'));
    $question = VacancyQuestion::factory()->create(['tenant_id' => $test->a->id, 'vacancy_id' => $test->vacancy->id, 'text' => '¿Cuántos años de experiencia tiene?', 'type' => QuestionType::Text, 'position' => 1]);
    $license = VacancyQuestion::factory()->create(['tenant_id' => $test->a->id, 'vacancy_id' => $test->vacancy->id, 'text' => 'Adjunte su licencia', 'type' => QuestionType::File, 'position' => 2]);
    $application = Application::factory()->create(['tenant_id' => $test->a->id, 'candidate_id' => $test->itzel->id, 'vacancy_id' => $test->vacancy->id]);
    $disk->put('recruitment/old.pdf', '%PDF-viejo');
    $disk->put('recruitment/new.pdf', '%PDF-nuevo');
    $disk->put('recruitment/license.pdf', '%PDF-licencia');
    CandidateFile::factory()->create(['tenant_id' => $test->a->id, 'candidate_id' => $test->itzel->id, 'kind' => 'cv', 'path' => 'recruitment/old.pdf', 'original_name' => 'cv.pdf', 'created_at' => now()->subMonth()]);
    CandidateFile::factory()->create(['tenant_id' => $test->a->id, 'candidate_id' => $test->itzel->id, 'kind' => 'cv', 'path' => 'recruitment/new.pdf', 'original_name' => 'cv.pdf']);
    $attachment = CandidateFile::factory()->create(['tenant_id' => $test->a->id, 'candidate_id' => $test->itzel->id, 'application_id' => $application->id, 'kind' => 'attachment', 'path' => 'recruitment/license.pdf', 'original_name' => 'licencia.pdf']);
    $application->update(['answers' => [$question->id => '7', $license->id => $attachment->id]]);
    $stage = PipelineStage::query()->where('vacancy_id', $test->vacancy->id)->where('type', StageType::Applied)->value('id');
    $kit = InterviewKit::factory()->create(['tenant_id' => $test->a->id, 'pipeline_stage_id' => $stage]);
    $criterion = JobCriterion::factory()->create(['tenant_id' => $test->a->id, 'vacancy_id' => $test->vacancy->id, 'text' => 'Lee planos eléctricos']);
    $kitQuestion = KitQuestion::factory()->create(['tenant_id' => $test->a->id, 'interview_kit_id' => $kit->id, 'job_criterion_id' => $criterion->id, 'text' => 'Cuénteme de un plano que leyó']);
    $interview = Interview::factory()->create(['tenant_id' => $test->a->id, 'application_id' => $application->id, 'pipeline_stage_id' => $stage, 'location' => 'Planta Apodaca']);
    Scorecard::factory()->create(['tenant_id' => $test->a->id, 'interview_id' => $interview->id, 'interviewer_key' => 'user:'.$test->owner->id, 'scores' => [$kitQuestion->id => 3], 'recommendation' => Recommendation::Yes, 'notes' => 'Explica con claridad.']);
    AiAssessment::factory()->create(['tenant_id' => $test->a->id, 'application_id' => $application->id, 'requested_by_user_id' => $test->owner->id, 'met_count' => 1, 'criteria_count' => 1,
        'verdicts' => [['criterion_id' => $criterion->id, 'verdict' => 'meets', 'quote' => 'Leí planos de la subestación']]]);
    Offer::factory()->sent()->create(['tenant_id' => $test->a->id, 'application_id' => $application->id]);
    CandidateConsent::factory()->create(['tenant_id' => $test->a->id, 'candidate_id' => $test->itzel->id, 'purpose' => ConsentPurpose::TalentPool]);

    return $application;
}

function arcoExport(Candidate $candidate): TestResponse
{
    return test()->get(route('tenant.recruitment.privacy.export', ['acme', $candidate->id]));
}

it('export contains everything and is audited', function (): void {
    arcoProcess($this);
    DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id]);
    DataRequest::factory()->answered()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id, 'type' => 'rectification', 'details' => 'Mi celular cambió.', 'received_at' => now()->addMinute()]);

    $response = arcoExport($this->itzel)->assertOk()->assertHeader('Content-Type', 'application/zip');
    $entries = arcoEntries($response->streamedContent());
    $data = json_decode($entries['datos.json'], true, flags: JSON_THROW_ON_ERROR);

    expect($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('.zip')->not->toContain('Itzel')
        ->and(array_keys($entries))->toEqualCanonicalizing(['datos.json', 'archivos/cv.pdf', 'archivos/cv (2).pdf', 'archivos/licencia.pdf'])
        ->and($entries['archivos/cv.pdf'])->toBe('%PDF-viejo')
        ->and($entries['archivos/cv (2).pdf'])->toBe('%PDF-nuevo')
        ->and($data['empresa'])->toBe('Aceros del Norte')
        ->and($data['contacto'])->toBe(['nombre' => 'Itzel Garza Ochoa', 'correo' => 'i.garza@correo.mx', 'celular' => '+528112345678', 'linkedin' => null])
        ->and($data['postulaciones'][0]['vacante'])->toBe('Técnico electricista')
        ->and($data['postulaciones'][0]['respuestas'])->toBe([
            ['pregunta' => '¿Cuántos años de experiencia tiene?', 'respuesta' => '7'],
            ['pregunta' => 'Adjunte su licencia', 'respuesta' => 'archivos/licencia.pdf'],
        ])
        ->and($data['postulaciones'][0]['entrevistas'][0]['lugar'])->toBe('Planta Apodaca')
        ->and($data['postulaciones'][0]['entrevistas'][0]['evaluaciones'])->toBe([[
            'calificaciones' => [['pregunta' => 'Cuénteme de un plano que leyó', 'calificacion' => 3]],
            'recomendacion' => 'Sí', 'notas' => 'Explica con claridad.', 'enviada' => '2026-11-27T18:00:00+00:00',
        ]])
        ->and($data['postulaciones'][0]['evaluaciones_ia'][0]['veredictos'])->toBe([['criterio' => 'Lee planos eléctricos', 'veredicto' => 'meets', 'cita' => 'Leí planos de la subestación']])
        ->and($data['postulaciones'][0]['ofertas'][0]['estado'])->toBe('Enviada')
        ->and(array_column($data['consentimientos'], 'finalidad'))->toBe(['Bolsa de talento'])
        ->and(array_column($data['archivos'], 'tipo'))->toEqualCanonicalizing(['CV', 'CV', 'Adjunto'])
        ->and($data['solicitudes'][0]['tipo'])->toBe('Acceso a sus datos')
        ->and($data['solicitudes'][0]['detalle'])->toBeNull()
        ->and($data['solicitudes'][1]['detalle'])->toBe('Mi celular cambió.')
        ->and(array_column($data['archivos'], 'archivo'))->toEqualCanonicalizing(['archivos/cv.pdf', 'archivos/cv (2).pdf', 'archivos/licencia.pdf']);
    // Who else took part is theirs, not the candidate's: no interviewer nor user of the company.
    expect($entries['datos.json'])->not->toContain('user:')->not->toContain((string) $this->owner->email);

    $audit = AuditEntry::query()->where('event', 'recruitment.candidate_exported')->sole();
    expect($audit->subject_id)->toBe($this->itzel->id)
        ->and($audit->actor_id)->toBe($this->owner->id)
        ->and($audit->metadata)->toBe(['count' => 3]);
});

it('exports only for whoever attends the privacy of candidates, only of the company', function (): void {
    $this->actingAs(memberOf($this->a, TenantRole::Recruiter));
    arcoExport($this->itzel)->assertForbidden();

    $this->actingAs($this->owner);
    $other = Candidate::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    arcoExport($other)->assertNotFound();
    expect(AuditEntry::query()->where('event', 'recruitment.candidate_exported')->exists())->toBeFalse();
});

it('a blocked candidate is exported only while a request of theirs is owed', function (): void {
    $this->itzel->update(['blocked_at' => now()]);
    arcoExport($this->itzel)->assertNotFound();

    $request = DataRequest::factory()->answered()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id]);
    arcoExport($this->itzel)->assertNotFound();

    // Answered, but the answer has not reached them: RH exports it to deliver it by other means.
    $request->update(['delivered_at' => null]);
    arcoExport($this->itzel)->assertOk();

    $request->update(['status' => 'open', 'answered_at' => null]);
    arcoExport($this->itzel)->assertOk();
});

it('ARCO due in 5 days shows in Humi standing', function (): void {
    resolve(FileDataRequest::class)->handle($this->itzel);
    $standing = fn (): int => resolve(RecruitmentStanding::class)->current()->dataRequestsDueSoon;
    $received = CarbonImmutable::now();

    $this->travelTo($received->addDays(14));
    expect($standing())->toBe(0);

    $this->travelTo($received->addDays(15));
    expect($standing())->toBe(1);

    $this->travelTo($received->addDays(25));
    expect($standing())->toBe(1);

    // Answered is not enough: it is owed until the answer reaches the person (R28).
    DataRequest::query()->update(['status' => 'answered', 'answered_at' => now()]);
    expect($standing())->toBe(1);

    DataRequest::query()->update(['delivered_at' => now()]);
    expect($standing())->toBe(0);
});

/** Answers the request from «Privacidad» and gives the download link its email carries. */
function arcoAnswered(object $test, DataRequest $request): string
{
    $test->post(route('tenant.recruitment.privacy.answer', ['acme', $request->id]))->assertRedirect();
    $url = null;
    Notification::assertSentOnDemand(DataRequestAnswered::class, function (DataRequestAnswered $mail, array $channels, AnonymousNotifiable $to) use (&$url): bool {
        $url = $mail->toMail($to)->actionUrl;

        return true;
    });

    return (string) parse_url((string) $url, PHP_URL_PATH);
}

/** «Descargar mis datos»: a send from this site, without a session. */
function arcoDownload(string $path, string $site = 'same-origin'): TestResponse
{
    return test()->post($path, [], ['Sec-Fetch-Site' => $site]);
}

it('answering an access request emails a link to download the data once, never the data itself', function (): void {
    arcoProcess($this);
    $request = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id]);

    $path = arcoAnswered($this, $request);
    $this->post(route('tenant.recruitment.privacy.answer', ['acme', $request->id]))->assertRedirect();

    expect($request->refresh()->only(['status', 'answered_by_user_id']))->toBe(['status' => 'answered', 'answered_by_user_id' => $this->owner->id])
        ->and($request->answered_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($path)->toMatch('#^/empleos/acme/mis-datos/[0-9a-f]{64}$#')
        ->and($request->download_token_hash)->toBe(hash('sha256', basename($path)))
        ->and($request->download_expires_at?->toIso8601String())->toBe(now()->addDays(7)->toIso8601String());
    Notification::assertSentOnDemandTimes(DataRequestAnswered::class, 1);
    Notification::assertSentOnDemand(DataRequestAnswered::class, function (DataRequestAnswered $mail, array $channels, AnonymousNotifiable $to): bool {
        $message = $mail->toMail($to);

        return $to->routes['mail'] === 'i.garza@correo.mx' && $message->subject === 'Respondimos su solicitud sobre sus datos'
            && $message->rawAttachments === [] && $message->attachments === [] && $message->actionText === 'Descargar mis datos'
            && str_contains(implode(' ', $message->outroLines), 'sirve una sola vez y vence en 7 días');
    });
    expect(AuditEntry::query()->where('event', 'recruitment.data_request_answered')->sole()->metadata)->toBe(['kind' => 'access']);

    // Opening the link spends nothing (a mail filter opens links first); the button downloads, once.
    $this->get($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->component('recruitment/public/data-download')->where('company', 'Aceros del Norte')->where('expired', false));
    $this->get($path)->assertOk();
    $download = arcoDownload($path)->assertOk()->assertHeader('Content-Type', 'application/zip');
    expect(arcoEntries($download->streamedContent()))->toHaveKey('datos.json')
        ->and($download->headers->getCookies())->toBe([]);
    arcoDownload($path)->assertStatus(410)->assertInertia(fn (Assert $page) => $page->component('recruitment/public/data-download')->where('expired', true));
    $this->get($path)->assertStatus(410);

    $export = AuditEntry::query()->where('event', 'recruitment.candidate_exported')->sole();
    expect($export->only(['subject_id', 'actor_id', 'tenant_id']))->toBe(['subject_id' => $this->itzel->id, 'actor_id' => null, 'tenant_id' => $this->a->id])
        ->and($export->metadata)->toBe(['count' => 3, 'channel' => 'candidate']);
});

it('the download link expires in 7 days', function (): void {
    $path = arcoAnswered($this, DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id]));

    $this->travel(7)->days();
    $this->travel(1)->second();

    $this->get($path)->assertStatus(410);
    arcoDownload($path)->assertStatus(410);
    expect(AuditEntry::query()->where('event', 'recruitment.candidate_exported')->exists())->toBeFalse();
});

it('the download works for someone blocked meanwhile: the answer is owed', function (): void {
    $path = arcoAnswered($this, DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id]));
    $this->itzel->update(['blocked_at' => now()]);

    arcoDownload($path)->assertOk()->assertHeader('Content-Type', 'application/zip');
});

it('a link opens only its own request, of its own company, and only from this site', function (): void {
    $path = arcoAnswered($this, DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id]));
    $other = Tenant::factory()->create(['slug' => 'otra']);

    $this->get(str_replace('/acme/', '/otra/', $path))->assertStatus(410);
    arcoDownload(str_replace('/acme/', '/otra/', $path))->assertStatus(410);
    arcoDownload('/empleos/acme/mis-datos/'.str_repeat('ab', 32))->assertStatus(410);
    arcoDownload($path, 'cross-site')->assertForbidden();
    expect($other->id)->not->toBe($this->a->id)
        ->and(AuditEntry::query()->where('event', 'recruitment.candidate_exported')->exists())->toBeFalse();

    arcoDownload($path)->assertOk();
});

it('other requests are answered by email without a link', function (): void {
    arcoAnswered($this, DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id, 'type' => 'opposition']));

    Notification::assertSentOnDemand(DataRequestAnswered::class, fn (DataRequestAnswered $mail, array $channels, AnonymousNotifiable $to): bool => $mail->toMail($to)->actionUrl === null);
});

it('an answer whose email never left shows in «Privacidad», and RH sends it again with a new link', function (): void {
    $request = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id]);
    $first = arcoAnswered($this, $request);

    (new SendDataRequestAnswer($this->a->id, $request->id))->failed(new RuntimeException('smtp down'));

    $this->get(route('tenant.recruitment.privacy.index', ['acme', 'tab' => 'answered']))->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0.deliveryFailed', true)
        ->where('requests.data.0.resendUrl', route('tenant.recruitment.privacy.resend', ['acme', $request->id])));

    $this->post(route('tenant.recruitment.privacy.resend', ['acme', $request->id]))->assertRedirect();

    expect($request->refresh()->delivery_failed_at)->toBeNull();
    Notification::assertSentOnDemandTimes(DataRequestAnswered::class, 2);
    arcoDownload($first)->assertStatus(410);
    $this->actingAs(memberOf($this->a, TenantRole::Recruiter))->post(route('tenant.recruitment.privacy.resend', ['acme', $request->id]))->assertForbidden();
});

it('a failed send stays owed: the clock still runs, in «Privacidad» and for Humi', function (): void {
    $request = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id, 'received_at' => now()->subDays(17), 'due_on' => '2026-11-30']);
    // The email is held in the queue, and every try fails.
    Illuminate\Support\Facades\Bus::fake([SendDataRequestAnswer::class]);
    resolve(AnswerDataRequest::class)->handle($request, $this->owner->id);
    (new SendDataRequestAnswer($this->a->id, $request->id))->failed(new RuntimeException('smtp down'));

    expect($request->refresh()->status)->toBe('answered')
        ->and($request->delivered_at)->toBeNull()
        ->and(resolve(RecruitmentStanding::class)->current()->dataRequestsDueSoon)->toBe(1);
    $this->get(route('tenant.recruitment.privacy.index', 'acme'))->assertInertia(fn (Assert $page) => $page
        ->where('counts', ['open' => 1, 'answered' => 0, 'blocked' => 0])
        ->where('requests.data.0.dueOn', '2026-11-30')
        ->where('requests.data.0.delivered', false)
        ->where('requests.data.0.deliveryFailed', true)
        ->where('requests.data.0.deliverUrl', route('tenant.recruitment.privacy.deliver', ['acme', $request->id]))
        // The notice of the first due follows the answer up: it is answered already.
        ->where('requests.data.0.answeredOn', '27 nov')
        ->where('requests.data.0.resendUrl', route('tenant.recruitment.privacy.resend', ['acme', $request->id])));
});

it('a successful send fulfils the request', function (): void {
    $request = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id, 'due_on' => '2026-11-30']);

    arcoAnswered($this, $request);

    expect($request->refresh()->delivered_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and(resolve(RecruitmentStanding::class)->current()->dataRequestsDueSoon)->toBe(0);
    $this->get(route('tenant.recruitment.privacy.index', 'acme'))->assertInertia(fn (Assert $page) => $page
        ->where('counts', ['open' => 0, 'answered' => 1, 'blocked' => 0]));
    $this->get(route('tenant.recruitment.privacy.index', ['acme', 'tab' => 'answered']))->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0.delivered', true)
        ->where('requests.data.0.deliverUrl', null));
});

it('a candidate without an email is owed until RH records a delivery by other means, which is audited', function (): void {
    $pedro = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Pedro Salinas', 'email' => null, 'employee_id' => App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $this->a->id])->id]);
    $request = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $pedro->id, 'due_on' => '2026-11-30']);
    $deliver = fn (array $data): TestResponse => $this->from(route('tenant.recruitment.privacy.index', 'acme'))->post(route('tenant.recruitment.privacy.deliver', ['acme', $request->id]), $data);

    // Answering first: until then there is nothing to deliver.
    $deliver(['note' => 'En mano', 'delivered_on' => '2026-11-27'])->assertNotFound();
    $this->post(route('tenant.recruitment.privacy.answer', ['acme', $request->id]))->assertRedirect();

    Notification::assertNothingSent();
    expect($request->refresh()->delivered_at)->toBeNull()
        ->and(resolve(RecruitmentStanding::class)->current()->dataRequestsDueSoon)->toBe(1);
    $this->get(route('tenant.recruitment.privacy.index', 'acme'))->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0.noEmail', true)
        ->where('requests.data.0.delivered', false));

    $deliver([])->assertSessionHasErrors(['note', 'delivered_on']);
    $deliver(['note' => 'En mano', 'delivered_on' => '2026-11-28'])->assertSessionHasErrors('delivered_on');
    $deliver(['note' => str_repeat('a', 501), 'delivered_on' => '2026-11-27'])->assertSessionHasErrors('note');
    // Never before it was answered (today).
    $deliver(['note' => 'En mano', 'delivered_on' => '2026-11-26'])->assertSessionHasErrors('delivered_on');
    $deliver(['note' => 'Se la entregamos en una memoria USB en recepción.', 'delivered_on' => '2026-11-27'])->assertSessionHasNoErrors()->assertRedirect();

    expect($request->refresh()->only(['delivery_note']))->toBe(['delivery_note' => 'Se la entregamos en una memoria USB en recepción.'])
        ->and($request->delivered_at?->setTimezone('America/Mexico_City')->toDateString())->toBe('2026-11-27')
        ->and(resolve(RecruitmentStanding::class)->current()->dataRequestsDueSoon)->toBe(0)
        ->and(AuditEntry::query()->where('event', 'recruitment.data_request_delivered')->sole()->only(['subject_id', 'actor_id', 'metadata']))
        ->toEqual(['subject_id' => $request->id, 'actor_id' => $this->owner->id, 'metadata' => ['kind' => 'access', 'date' => '2026-11-27']]);
    $this->actingAs(memberOf($this->a, TenantRole::Recruiter))->post(route('tenant.recruitment.privacy.deliver', ['acme', $request->id]), ['note' => 'x', 'delivered_on' => '2026-11-26'])->assertForbidden();
});

it('sending an answer again is audited', function (): void {
    $request = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id]);
    arcoAnswered($this, $request);

    $this->post(route('tenant.recruitment.privacy.resend', ['acme', $request->id]))->assertRedirect();

    expect(AuditEntry::query()->where('event', 'recruitment.data_request_resent')->sole()->only(['subject_id', 'actor_id', 'metadata']))
        ->toBe(['subject_id' => $request->id, 'actor_id' => $this->owner->id, 'metadata' => ['kind' => 'access']]);
});

it('RH sends again only an answered request', function (): void {
    $open = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id]);

    $this->post(route('tenant.recruitment.privacy.resend', ['acme', $open->id]))->assertNotFound();
    Notification::assertNothingSent();
});

it('answers only a request of the company, for whoever attends the privacy of candidates', function (): void {
    $other = Tenant::factory()->create();
    $foreign = DataRequest::factory()->create(['tenant_id' => $other->id, 'candidate_id' => Candidate::factory()->create(['tenant_id' => $other->id])->id]);
    $mine = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id]);

    $this->post(route('tenant.recruitment.privacy.answer', ['acme', $foreign->id]))->assertNotFound();
    $this->actingAs(memberOf($this->a, TenantRole::Recruiter))->post(route('tenant.recruitment.privacy.answer', ['acme', $mine->id]))->assertForbidden();

    expect($mine->refresh()->status)->toBe('open');
    Notification::assertNothingSent();
});

it('answering twice at once answers once', function (): void {
    $request = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id]);

    expect(resolve(AnswerDataRequest::class)->handle($request, $this->owner->id))->toBeTrue()
        ->and(resolve(AnswerDataRequest::class)->handle($request, $this->owner->id))->toBeFalse();
});

it('lists the open requests, the first due on top, with their 20-day clock', function (): void {
    $fernando = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Fernando Leal Ibarra', 'email' => 'fleal@correo.mx']);
    DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $fernando->id, 'received_at' => now()->subDays(8), 'due_on' => '2026-12-09']);
    DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id, 'received_at' => now()->subDays(16), 'due_on' => '2026-12-01']);
    DataRequest::factory()->answered()->create(['tenant_id' => $this->a->id, 'candidate_id' => $fernando->id, 'type' => 'opposition']);
    DataRequest::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);

    $this->get(route('tenant.recruitment.privacy.index', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('recruitment/privacy')
        ->where('tab', 'open')
        ->where('counts', ['open' => 2, 'answered' => 1, 'blocked' => 0])
        ->where('today', '2026-11-27')
        ->where('dataRequestDays', 20)
        ->has('requests.data', 2)
        ->where('requests.data.0.who', 'Itzel Garza Ochoa')
        ->where('requests.data.0.email', 'i.garza@correo.mx')
        ->where('requests.data.0.kind', 'Acceso a sus datos')
        ->where('requests.data.0.receivedOn', '11 nov')
        ->where('requests.data.0.dueOn', '2026-12-01')
        ->where('requests.data.0.exportUrl', route('tenant.recruitment.privacy.export', ['acme', $this->itzel->id]))
        ->where('requests.data.0.answerUrl', fn (string $url): bool => str_ends_with($url, '/answer'))
        ->where('requests.data.1.who', 'Fernando Leal Ibarra')
        ->where('blocked', []));

    $this->get(route('tenant.recruitment.privacy.index', ['acme', 'tab' => 'answered']))->assertInertia(fn (Assert $page) => $page
        ->has('requests.data', 1)
        ->where('requests.data.0.kind', 'Oposición al uso de sus datos')
        ->where('requests.data.0.answeredOn', '27 nov'));

    $this->get(route('tenant.recruitment.privacy.index', ['acme', 'q' => 'fleal']))->assertInertia(fn (Assert $page) => $page
        ->has('requests.data', 1)
        ->where('requests.data.0.who', 'Fernando Leal Ibarra'));
});

it('the blocked show as how many are erased on each day, never who', function (): void {
    foreach (['2026-11-20 18:00:00', '2026-11-20 20:00:00', '2026-11-25 18:00:00'] as $blocked) {
        Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Mónica Saldaña Ríos', 'email' => 'monica'.md5($blocked).'@example.com', 'blocked_at' => $blocked]);
    }
    $hidden = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Diana Quiroga Peña', 'email' => 'diana@example.com', 'blocked_at' => now()]);
    DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $hidden->id]);

    $response = $this->get(route('tenant.recruitment.privacy.index', ['acme', 'tab' => 'blocked']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('counts.blocked', 4)
        ->where('blocked', [['deletesOn' => '20 dic', 'count' => 2], ['deletesOn' => '25 dic', 'count' => 1], ['deletesOn' => '27 dic', 'count' => 1]])
        ->has('requests.data', 0));
    $open = $this->get(route('tenant.recruitment.privacy.index', 'acme'))->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0.who', 'Candidato bloqueado')
        ->where('requests.data.0.email', null));

    foreach ([$response, $open] as $page) {
        expect($page->getContent())->not->toContain('Mónica')->not->toContain('Diana')->not->toContain('monica')->not->toContain('diana@');
    }
});

it('the privacy page is for whoever attends the privacy of candidates', function (): void {
    $this->actingAs(memberOf($this->a, TenantRole::Recruiter))->get(route('tenant.recruitment.privacy.index', 'acme'))->assertForbidden();
});

it('the candidates to export are searched on the server, a few at a time, never the blocked', function (): void {
    Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Itzel Bloqueada', 'blocked_at' => now()]);
    Candidate::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'name' => 'Itzel de otra empresa']);

    $this->getJson(route('tenant.recruitment.privacy.candidates', ['acme', 'q' => 'itzel']))->assertOk()
        ->assertExactJson([['value' => $this->itzel->id, 'label' => 'Itzel Garza Ochoa · i.garza@correo.mx']]);
});

it('a candidate in a process or hired is exported too, with what they have', function (): void {
    Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id, 'vacancy_id' => $this->vacancy->id, 'disposition' => Disposition::Hired, 'disposed_at' => now()]);

    $data = json_decode(arcoEntries(arcoExport($this->itzel)->assertOk()->streamedContent())['datos.json'], true, flags: JSON_THROW_ON_ERROR);

    expect($data['postulaciones'][0]['estado'])->toBe('Contratada')
        ->and($data['archivos'])->toBe([]);
});

it('names in Spanish every state, recommendation, kind of file, purpose and request the copy carries', function (): void {
    foreach (Disposition::cases() as $n => $disposition) {
        $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $this->a->id]);
        $application = Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id, 'vacancy_id' => $vacancy->id, 'disposition' => $disposition,
            'disposed_at' => $disposition === Disposition::Active ? null : now(), 'applied_at' => now()->subDays(10 - $n)]);
    }
    // One offer in play per application: each state on an application of its own, after those five.
    foreach (App\Modules\Recruitment\Enums\OfferStatus::cases() as $n => $status) {
        $offered = Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id, 'vacancy_id' => Vacancy::factory()->open()->create(['tenant_id' => $this->a->id])->id, 'applied_at' => now()->addMinutes($n)]);
        Offer::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $offered->id, 'version' => 1, 'status' => $status]);
    }
    $interview = Interview::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $application->id]);
    foreach (Recommendation::cases() as $n => $recommendation) {
        Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $interview->id, 'interviewer_key' => "employee:0b4f2a8e-1c3d-4e5f-8a9b-0c1d2e3f4a5{$n}", 'scores' => [], 'recommendation' => $recommendation, 'submitted_at' => now()->addMinutes($n)]);
    }
    foreach (['cv', 'attachment', 'offer_letter'] as $n => $kind) {
        Storage::disk(config()->string('filesystems.recruitment_files'))->put("recruitment/{$kind}.pdf", '%PDF-1.4');
        CandidateFile::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id, 'kind' => $kind, 'path' => "recruitment/{$kind}.pdf", 'created_at' => now()->addMinutes($n)]);
    }
    foreach (ConsentPurpose::cases() as $n => $purpose) {
        CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id, 'purpose' => $purpose, 'given_at' => now()->subMinutes(10 - $n)]);
    }
    foreach (App\Modules\Recruitment\Enums\DataRequestType::cases() as $n => $type) {
        DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->itzel->id, 'type' => $type, 'received_at' => now()->subMinutes(10 - $n)]);
    }

    $data = json_decode(arcoEntries(arcoExport($this->itzel)->assertOk()->streamedContent())['datos.json'], true, flags: JSON_THROW_ON_ERROR);

    expect(array_column(array_slice($data['postulaciones'], 0, 5), 'estado'))->toBe(['En proceso', 'Terminó sin contratación', 'Retirada', 'Contratada', 'Terminó al cerrarse la vacante'])
        ->and(array_column(array_merge(...array_column(array_slice($data['postulaciones'], 5), 'ofertas')), 'estado'))->toBe(['Borrador', 'Por aprobar', 'Aprobada', 'Enviada', 'Aceptada', 'Declinada', 'Retirada', 'Reemplazada'])
        ->and(array_column($data['postulaciones'][4]['entrevistas'][0]['evaluaciones'], 'recomendacion'))->toBe(['Definitivamente no', 'No', 'Sí', 'Definitivamente sí'])
        ->and(array_column($data['archivos'], 'tipo'))->toBe(['CV', 'Adjunto', 'Carta de oferta firmada'])
        ->and(array_column($data['consentimientos'], 'finalidad'))->toBe(['Proceso de selección', 'Bolsa de talento', 'Aviso de revisión con IA', 'Avisos por WhatsApp'])
        ->and(array_column($data['solicitudes'], 'tipo'))->toBe(['Acceso a sus datos', 'Rectificación de sus datos', 'Cancelación de sus datos', 'Oposición al uso de sus datos']);
});

it('lists twenty requests a page', function (): void {
    foreach (Candidate::factory()->count(21)->create(['tenant_id' => $this->a->id]) as $person) {
        DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $person->id]);
    }

    $this->get(route('tenant.recruitment.privacy.index', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('requests.per_page', 20)->has('requests.data', 20)->where('requests.total', 21));
});

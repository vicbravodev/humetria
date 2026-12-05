<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Leave\Actions\AcknowledgeStatement;
use App\Modules\Leave\Actions\ConfirmStartDate;
use App\Modules\Leave\Actions\GrantEntitlements;
use App\Modules\Leave\Http\Controllers\PortalStatementController;
use App\Modules\Leave\Http\Controllers\StatementController;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveStartDateReview;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Leave\Support\RecordPages;
use App\Modules\Leave\Support\StatementSheet;
use App\Modules\Leave\Support\StatementSignableSource;
use App\Modules\Organization\Models\Employee;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\WorkerKeys;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PanelSigning;
use Tests\Support\SoftAuthenticator;

mutates(StatementSignableSource::class, AcknowledgeStatement::class, PortalStatementController::class, StatementController::class, StatementSheet::class, RecordPages::class);

/*
 * The annual statement of vacations (criterio C-10, LFT art. 81) is signed (spec «Firma por documento» §7): the person reads
 * it, draws the signature and confirms with their key, or signs at the center's tablet with their badge and PIN. The statement
 * is computed on the fly, so the acta keeps the text as it was signed. Without a key, the confirmation without a signature of
 * before. Only issuing it again asks again.
 */
beforeEach(function (): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    // 18:00 UTC is noon in Mexico City.
    $this->travelTo('2026-03-16 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']);
    workIn($this->tenant);
    LeaveSetting::factory()->create(['tenant_id' => $this->tenant->id, 'tracking_since' => '2025-01-01']);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís', 'hired_on' => '2024-03-15']);
    $this->period = LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'years_of_service' => 2, 'anniversary_on' => '2026-03-15', 'statutory_days' => 14, 'extra_days' => 2, 'premium_percent' => 30]);
    $this->statement = LeaveStatement::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'leave_entitlement_id' => $this->period->id, 'issued_at' => '2026-03-15 18:00:00']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** The text Ana signs of her 2026 statement, as it reads now. */
const ANA_STATEMENT_TEXT = "Constancia de vacaciones\nAcme\nArtículo 81 de la Ley Federal del Trabajo\n\nPersona: Ana Solís\nAntigüedad: 2 años, desde el 15 de marzo de 2024\nVacaciones: 16 días\nDisfrute: desde el 15 de marzo de 2026; dentro de los seis meses siguientes, antes del 15 de septiembre de 2026\nPrima: 30 % sobre los días de vacaciones\nEmitida el 15 de marzo de 2026\n\nEsta constancia la entrega la empresa cada año, como lo pide el artículo 81 de la Ley Federal del Trabajo.\n\nFirmo que recibí esta constancia.";

function statementSource(): StatementSignableSource
{
    return resolve(StatementSignableSource::class);
}

/** A phone holding a key of `$person`, linked as WorkerAccess links it. */
function statementPhone(Employee $person): SoftAuthenticator
{
    $phone = new SoftAuthenticator;
    $keys = resolve(WorkerKeys::class);
    $key = $keys->verifyRegistration($person->id, $phone->create($keys->registrationOptions($person->id, 'Persona')));
    WorkerCredential::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'credential_id' => $key?->credentialId, 'public_key' => $key?->publicKey]);

    return $phone;
}

/** The addresses of signing `$statement` in the person's pages. */
function statementSignUrls(LeaveStatement $statement): array
{
    $at = ['tenant' => 'acme', 'kind' => 'leave.statement', 'reference' => $statement->id];

    return ['show' => route('signatures.portal.show', $at), 'options' => route('signatures.portal.options', $at), 'store' => route('signatures.portal.store', $at)];
}

/** `$person` begins signing `$statement` from their phone, with a stroke: gives the pending and the key's options. */
function beginStatementSigning(Employee $person, LeaveStatement $statement): array
{
    asPerson($person->id);

    return test()->postJson(statementSignUrls($statement)['options'], ['stroke' => PanelSigning::STROKE])->assertOk()->json();
}

/** `$person` signs `$statement` from their phone: begin, then the key's answer. */
function signStatementFromPhone(Employee $person, LeaveStatement $statement, SoftAuthenticator $phone): TestResponse
{
    $begun = beginStatementSigning($person, $statement);

    return test()->postJson(statementSignUrls($statement)['store'], ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $person->id)]);
}

/** `$person` signs `$statement` at the center's tablet, with the badge and the PIN, as the tablet does. */
function signStatementAtTablet(Employee $person, LeaveStatement $statement): string
{
    $badge = WorkerBadge::factory()->withCode('K7M2Q9XR4T8P')->withPin('482913')->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id]);
    $source = statementSource();
    $document = $source->find('leave.statement', $statement->id, Signer::person($person->id)) ?? throw new LogicException('Not asked.');
    $result = resolve(DocumentSignatures::class)->signWithBadge($document, $badge->id, $person->id, Stroke::fromInput(PanelSigning::STROKE) ?? throw new LogicException, fn (string $id, $frozen): bool => $source->signed($frozen, Signer::person($person->id), $id));

    return $result->signatureId ?? throw new LogicException($result->status);
}

it('hands out the statement as a document to sign, with a stroke, on the tablet too', function (): void {
    $document = statementSource()->find('leave.statement', $this->statement->id, Signer::person($this->ana->id));

    expect(statementSource()->kinds())->toBe(['leave.statement'])
        ->and(statementSource()->ability())->toBe('view-vacations')
        ->and($document?->kind)->toBe('leave.statement')
        ->and($document?->reference)->toBe($this->statement->id)
        ->and($document?->title)->toBe('Constancia de vacaciones 2026')
        ->and($document?->text)->toBe(ANA_STATEMENT_TEXT)
        ->and($document?->fileSha256)->toBeNull()
        ->and($document?->withStroke)->toBeTrue()
        ->and($document?->onTablet)->toBeTrue()
        ->and($document?->answer)->toBe([])
        ->and($document?->unsignedUrl)->toBe(route('portal.vacations.statements.show', ['acme', $this->statement->id]))
        ->and($document?->returnUrl)->toBe(route('portal.vacations.statements.show', ['acme', $this->statement->id]));
});

it('says one year and one day in the singular', function (): void {
    $this->period->update(['years_of_service' => 1, 'statutory_days' => 1, 'extra_days' => 0]);

    expect(statementSource()->find('leave.statement', $this->statement->id, Signer::person($this->ana->id))?->text)
        ->toContain("Antigüedad: 1 año, desde el 15 de marzo de 2024\nVacaciones: 1 día\n");
});

it('the person signs the statement with their key, and the statement keeps the acta id', function (): void {
    $phone = statementPhone($this->ana);
    Log::spy();

    signStatementFromPhone($this->ana, $this->statement, $phone)->assertOk()->assertJson(['redirect' => statementSignUrls($this->statement)['show']]);

    $acta = Signature::query()->sole();
    $statement = $this->statement->refresh();
    expect($acta->kind)->toBe('leave.statement')
        ->and($acta->reference)->toBe($this->statement->id)
        ->and($acta->signer_employee_id)->toBe($this->ana->id)
        ->and($acta->text)->toBe(ANA_STATEMENT_TEXT)
        ->and($statement->signature_id)->toBe($acta->id)
        ->and($statement->acknowledged_at?->toDateTimeString())->toBe('2026-03-16 18:00:00');
    Log::shouldHaveReceived('info')->with('leave.statement_acknowledged', ['statement_id' => $this->statement->id, 'employee_id' => $this->ana->id, 'signature_id' => $acta->id])->once();

    $this->get(route('portal.vacations.statements.show', ['acme', $this->statement->id]))->assertInertia(fn (Assert $page) => $page
        ->where('sheet.acknowledgedOn', '16 de marzo de 2026')
        ->where('signUrl', null)
        ->where('acta', ['line' => 'Firmada por Ana Solís el 16 de marzo de 2026 · Acta '.SignatureFolio::of($acta), 'url' => route('signatures.portal.print', ['acme', $acta->id])]));
});

it('the person signs the statement at the tablet', function (): void {
    $id = signStatementAtTablet($this->ana, $this->statement);

    expect(Signature::query()->sole()->method->value)->toBe('badge')
        ->and($this->statement->refresh()->signature_id)->toBe($id)
        ->and($this->statement->acknowledged_at)->not->toBeNull();
});

it('a person whose profile is still incomplete is asked to sign, is counted, and signs under their name', function (): void {
    $this->ana->update(['area_id' => null, 'job_title' => null, 'gender' => null, 'work_center_id' => null]);

    expect(statementSource()->pendingFor(Signer::person($this->ana->id)))->toHaveCount(1)
        ->and(statementSource()->pendingCount())->toBe(1);

    signStatementFromPhone($this->ana, $this->statement, statementPhone($this->ana))->assertOk();

    expect(Signature::query()->sole()->text)->toBe(ANA_STATEMENT_TEXT)
        ->and($this->statement->refresh()->acknowledged_at)->not->toBeNull();
});

it('the signed text stays the same after the balances move, and issuing the statement again asks for it again', function (): void {
    // Ana joined on 1 June 2020 and got her fifth year (20 days) on 1 June 2025; RH then corrects her start to 1 June 2019.
    $this->travelTo('2025-06-01 18:00:00');
    $beto = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beto Ramos', 'hired_on' => '2020-06-01']);
    resolve(GrantEntitlements::class)->handle();
    workIn($this->tenant);
    $statement = LeaveStatement::query()->where('employee_id', $beto->id)->sole();
    signStatementAtTablet($beto, $statement);
    $signed = Signature::query()->sole();

    $beto->update(['hired_on' => '2019-06-01']);
    resolve(GrantEntitlements::class)->handle();
    workIn($this->tenant);
    $this->travelTo('2025-06-03 18:00:00');
    resolve(ConfirmStartDate::class)->handle(LeaveStartDateReview::query()->where('employee_id', $beto->id)->sole()->id, User::factory()->create()->id);
    workIn($this->tenant);

    $again = statementSource()->find('leave.statement', $statement->id, Signer::person($beto->id));
    expect($signed->refresh()->text)->toContain("Antigüedad: 5 años, desde el 1 de junio de 2020\nVacaciones: 20 días\n")
        ->and($statement->refresh()->signature_id)->toBeNull()
        ->and($statement->acknowledged_at)->toBeNull()
        ->and($again?->text)->toContain("Antigüedad: 6 años, desde el 1 de junio de 2019\nVacaciones: 22 días\n")
        ->and($again?->text)->not->toBe($signed->text);
});

it('prints the statement with its acta instead of the line to sign by hand, in the portal and in the panel', function (): void {
    signStatementFromPhone($this->ana, $this->statement, statementPhone($this->ana))->assertOk();
    $line = 'Firmada por Ana Solís el 16 de marzo de 2026 · Acta '.SignatureFolio::of(Signature::query()->sole());

    $this->get(route('portal.vacations.statements.print', ['acme', $this->statement->id]))->assertOk()->assertSee($line)->assertDontSee('Nombre y firma de quien recibe')->assertDontSee('Recibida por');
    $this->actingAs($this->hr)->get(route('tenant.vacations.statements.print', ['acme', $this->statement->id]))->assertOk()->assertSee($line)->assertDontSee('Nombre y firma de quien recibe');
});

it('gives RH the statement page with its acta, never its stroke nor its text', function (): void {
    signStatementAtTablet($this->ana, $this->statement);
    $acta = Signature::query()->sole();

    $response = $this->actingAs($this->hr)->get(route('tenant.vacations.statements.show', ['acme', $this->statement->id]))->assertInertia(fn (Assert $page) => $page
        ->where('acta', ['line' => 'Firmada por Ana Solís el 16 de marzo de 2026 · Acta '.SignatureFolio::of($acta), 'url' => route('tenant.signatures.print', ['acme', $acta->id])])
        ->where('ackLabel', 'Firmado en la tableta · folio '.SignatureFolio::of($acta)));

    expect((string) $response->getContent())->not->toContain('strokes')->not->toContain('Firmo que recibí');
});

it('says a confirmation without a signature is one, with no acta', function (): void {
    resolve(AcknowledgeStatement::class)->handle($this->ana->id, $this->statement->id);

    $this->actingAs($this->hr)->get(route('tenant.vacations.statements.show', ['acme', $this->statement->id]))->assertInertia(fn (Assert $page) => $page
        ->where('acta', null)->where('ackLabel', 'Confirmación sin firma'));
    asPerson($this->ana->id);
    $this->get(route('portal.vacations.statements.show', ['acme', $this->statement->id]))->assertInertia(fn (Assert $page) => $page->where('acta', null)->where('signUrl', null));
    $this->get(route('portal.vacations.statements.print', ['acme', $this->statement->id]))->assertSee('Recibida por Ana Solís el 16 de marzo de 2026');
});

it('finds only an own statement not yet confirmed, of an active person in a company with Vacaciones', function (string $case): void {
    $signer = Signer::person($this->ana->id);
    $reference = $this->statement->id;
    $answer = [];
    match ($case) {
        'an account' => $signer = Signer::account($this->hr->id),
        'an answer' => $answer = ['received' => true],
        'an uppercase reference' => $reference = strtoupper($reference),
        'not an id' => $reference = 'statement-1',
        'another person' => $signer = Signer::person(Employee::factory()->create(['tenant_id' => $this->tenant->id])->id),
        'confirmed' => resolve(AcknowledgeStatement::class)->handle($this->ana->id, $this->statement->id),
        'left the company' => $this->ana->update(['deactivated_at' => now()]),
        'Vacaciones stopped' => resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone'))),
        'another company' => $reference = LeaveStatement::factory()->create()->id,
    };

    expect(statementSource()->find('leave.statement', $reference, $signer, $answer))->toBeNull()
        ->and(statementSource()->find('seating.risks', $this->statement->id, Signer::person($this->ana->id)))->toBeNull();
})->with(['an account', 'an answer', 'an uppercase reference', 'not an id', 'another person', 'confirmed', 'left the company', 'Vacaciones stopped', 'another company']);

it('opens no statement of another company to sign, even with its id', function (): void {
    $foreign = LeaveStatement::factory()->create();
    statementPhone($this->ana);
    asPerson($this->ana->id);

    $this->get(statementSignUrls($foreign)['show'])->assertNotFound();
});

it('keeps nothing when the statement changed after it was found: confirmed, issued again or of someone else', function (string $case): void {
    $document = statementSource()->find('leave.statement', $this->statement->id, Signer::person($this->ana->id)) ?? throw new LogicException;
    $signer = Signer::person($this->ana->id);
    match ($case) {
        'confirmed without a signature' => resolve(AcknowledgeStatement::class)->handle($this->ana->id, $this->statement->id),
        'issued again' => $this->period->update(['years_of_service' => 3, 'statutory_days' => 16]),
        'someone else' => $signer = Signer::person(Employee::factory()->create(['tenant_id' => $this->tenant->id])->id),
        'an account' => $signer = Signer::account($this->hr->id),
    };
    $before = $this->statement->refresh()->only(['acknowledged_at', 'signature_id']);

    expect(statementSource()->signed($document, $signer, '0b6c6a4e-2f7d-4c1a-9a51-6f3a1c2d9e10'))->toBeFalse()
        ->and($this->statement->refresh()->only(['acknowledged_at', 'signature_id']))->toEqual($before)
        ->and($this->statement->signature_id)->toBeNull();
})->with(['confirmed without a signature', 'issued again', 'someone else', 'an account']);

it('keeps nothing when the person confirmed in between: the acta goes with the acknowledgment or not at all', function (): void {
    $phone = statementPhone($this->ana);
    $begun = beginStatementSigning($this->ana, $this->statement);
    resolve(AcknowledgeStatement::class)->handle($this->ana->id, $this->statement->id);

    $this->postJson(statementSignUrls($this->statement)['store'], ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $this->ana->id)])->assertStatus(409);

    expect(Signature::query()->count())->toBe(0)->and($this->statement->refresh()->signature_id)->toBeNull();
});

it('waits for the statements not yet confirmed of the person, the oldest first, and counts those of people still active', function (): void {
    $older = LeaveEntitlement::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'years_of_service' => 1, 'anniversary_on' => '2025-03-15']);
    $first = LeaveStatement::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'leave_entitlement_id' => $older->id, 'issued_at' => '2025-03-15 18:00:00']);
    $gone = Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id]);
    LeaveStatement::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $gone->id, 'leave_entitlement_id' => LeaveEntitlement::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $gone->id])->id]);
    $done = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $doneStatement = LeaveStatement::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $done->id, 'leave_entitlement_id' => LeaveEntitlement::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $done->id])->id]);
    resolve(AcknowledgeStatement::class)->handle($done->id, $doneStatement->id);

    expect(array_map(fn ($document) => $document->reference, statementSource()->pendingFor(Signer::person($this->ana->id))))->toBe([$first->id, $this->statement->id])
        ->and(statementSource()->pendingFor(Signer::person($gone->id)))->toBe([])
        ->and(statementSource()->pendingFor(Signer::account($this->hr->id)))->toBe([])
        ->and(statementSource()->pendingCount())->toBe(2);

    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));
    expect(statementSource()->pendingCount())->toBe(0)
        ->and(statementSource()->pendingFor(Signer::person($this->ana->id)))->toBe([]);
});

it('refuses the confirmation without a signature to a person with a key, and sends them to sign', function (): void {
    statementPhone($this->ana);
    $slug = asPerson($this->ana->id);

    expect(Route::getRoutes()->getByName('portal.vacations.statements.acknowledge')?->gatherMiddleware())->toContain('worker.keyless:portal.vacations.show');
    $this->post(route('portal.vacations.statements.acknowledge', [$slug, $this->statement->id]))->assertStatus(409)->assertHeader('X-Inertia-Location', route('portal.vacations.show', $slug));

    expect($this->statement->refresh()->acknowledged_at)->toBeNull();
});

it('gives the statement page the way to sign, with or without a key', function (): void {
    $slug = asPerson($this->ana->id);
    $page = route('portal.vacations.statements.show', [$slug, $this->statement->id]);

    $this->get($page)->assertInertia(fn (Assert $page) => $page->where('hasKey', false)->where('signUrl', statementSignUrls($this->statement)['show'])->where('acta', null));

    statementPhone($this->ana);
    $this->get($page)->assertInertia(fn (Assert $page) => $page->where('hasKey', true));
});

it('prints the acta for its signer, for RH and for a viewer, and to nobody else', function (): void {
    signStatementFromPhone($this->ana, $this->statement, statementPhone($this->ana))->assertOk();
    $acta = Signature::query()->sole();
    $print = route('tenant.signatures.print', ['acme', $acta->id]);

    $this->get(route('signatures.portal.print', ['acme', $acta->id]))->assertOk()->assertSee('Firmo que recibí esta constancia.');
    $this->actingAs($this->hr)->get($print)->assertOk();
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get($print)->assertOk();
    $this->actingAs(memberOf($this->tenant, TenantRole::Committee))->get($print)->assertForbidden();
    $this->actingAs(memberOf(Tenant::factory()->create(['slug' => 'otra']), TenantRole::Hr))->get(route('tenant.signatures.print', ['otra', $acta->id]))->assertNotFound();

    workIn($this->tenant);
    expect(statementSource()->mayPrint('leave.statement', $this->statement->id, $this->hr->id))->toBeTrue()
        ->and(statementSource()->mayPrint('seating.risks', $this->statement->id, $this->hr->id))->toBeFalse()
        ->and(statementSource()->mayPrint('leave.statement', 'statement-1', $this->hr->id))->toBeFalse()
        ->and(statementSource()->mayPrint('leave.statement', LeaveStatement::factory()->create()->id, $this->hr->id))->toBeFalse();
});

it('says in the record of the person how each statement was received: the level and folio of its acta, or without a signature', function (): void {
    $older = LeaveEntitlement::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'years_of_service' => 1, 'anniversary_on' => '2025-03-15']);
    $first = LeaveStatement::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'leave_entitlement_id' => $older->id, 'issued_at' => '2025-03-15 18:00:00']);
    resolve(AcknowledgeStatement::class)->handle($this->ana->id, $first->id);
    $record = route('tenant.vacations.employees.show', ['acme', $this->ana->id]);

    $this->actingAs($this->hr)->get($record)->assertInertia(fn (Assert $page) => $page
        ->where('statements.0', ['id' => $this->statement->id, 'year' => 2026, 'issuedOn' => '2026-03-15', 'acknowledgedOn' => null, 'ackLabel' => null, 'actaUrl' => null])
        ->where('statements.1.ackLabel', 'Confirmación sin firma')->where('statements.1.actaUrl', null));

    signStatementAtTablet($this->ana, $this->statement);
    $acta = Signature::query()->sole();

    $response = $this->actingAs($this->hr)->get($record)->assertInertia(fn (Assert $page) => $page
        ->where('statements.0.ackLabel', 'Firmado en la tableta · folio '.SignatureFolio::of($acta))
        ->where('statements.0.actaUrl', route('tenant.signatures.print', ['acme', $acta->id])));
    expect((string) $response->getContent())->not->toContain('strokes')->not->toContain('Firmo que recibí');
});

it('reads every acta of the record at once, however many statements were signed', function (): void {
    $older = LeaveEntitlement::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'years_of_service' => 1, 'anniversary_on' => '2025-03-15']);
    $first = LeaveStatement::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'leave_entitlement_id' => $older->id, 'issued_at' => '2025-03-15 18:00:00']);
    $record = route('tenant.vacations.employees.show', ['acme', $this->ana->id]);
    $count = function () use ($record): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->hr)->get($record)->assertOk();

        return count(DB::getQueryLog());
    };
    signStatementAtTablet($this->ana, $this->statement);
    $count();
    $one = $count();

    WorkerBadge::query()->delete();
    signStatementAtTablet($this->ana, $first);

    expect($count())->toBe($one);
});

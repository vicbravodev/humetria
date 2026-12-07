<?php

declare(strict_types=1);

use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Telework\Actions\Acknowledge;
use App\Modules\Telework\Actions\PublishDocument;
use App\Modules\Telework\Actions\RequestAcknowledgements;
use App\Modules\Telework\Enums\AckChannel;
use App\Modules\Telework\Enums\DocumentKind;
use App\Modules\Telework\Http\Controllers\AcknowledgementController;
use App\Modules\Telework\Http\Controllers\PortalController;
use App\Modules\Telework\Models\Acknowledgement;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Telework\Models\TeleworkDocument;
use App\Modules\Telework\Support\DocumentSignableSource;
use App\Modules\Telework\Support\FileStore;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Telework\TeleworkerFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PanelSigning;
use Tests\Support\PortalSigning;

mutates(DocumentSignableSource::class, Acknowledge::class, AcknowledgementController::class, PortalController::class, FileStore::class);

/*
 * The acknowledgement of a NOM-037 document is signed (spec «Firma por documento» §7): the person reads it, draws the
 * signature and confirms with their key, or signs at the center's tablet with their badge and PIN; a Comisión member signs in
 * the panel with the account's key. A PDF is signed by the SHA-256 of its bytes. Without a key, the person still confirms
 * without a signature.
 */
const TELEWORK_PDF = "%PDF-1.4\n%%EOF\n";

beforeEach(function (): void {
    Queue::fake();
    Storage::fake(config()->string('filesystems.telework_files'));
    $this->travelTo('2026-05-04 15:30:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Monterrey']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'name' => 'Ana Ruiz']);
});

function documentSource(): DocumentSignableSource
{
    return resolve(DocumentSignableSource::class);
}

/** A PDF of `$kind` published in the center and asked of its audience. */
function teleworkPdf(DocumentKind $kind = DocumentKind::Policy, ?WorkCenter $center = null): TeleworkDocument
{
    $path = tempnam(sys_get_temp_dir(), 'doc');
    file_put_contents($path, TELEWORK_PDF);
    [$document] = resolve(PublishDocument::class)->handle($kind, $path, [($center ?? test()->center)->id], [], test()->hr->id);
    resolve(RequestAcknowledgements::class)->handle([$document->id]);

    return $document;
}

/** A Comisión member seated in the center, asked to confirm the risk information. */
function seatedDocumentReader(): App\Models\User
{
    $cora = memberOf(test()->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => test()->tenant->id, 'work_center_id' => test()->center->id, 'user_id' => $cora->id]);

    return $cora;
}

it('hands out a PDF as a document to sign by the hash of its bytes, on the tablet too', function (): void {
    $document = teleworkPdf();
    $found = documentSource()->find('telework.document', $document->id, Signer::person($this->ana->id));
    $hash = hash('sha256', TELEWORK_PDF);

    expect(documentSource()->kinds())->toBe(['telework.document'])
        ->and(documentSource()->ability())->toBe('view-telework')
        ->and($found?->reference)->toBe($document->id)
        ->and($found?->title)->toBe('Política de Teletrabajo · versión 1')
        ->and($found?->text)->toBe('Documento: Política de Teletrabajo, versión 1, archivo '.basename((string) $document->path).", huella {$hash}")
        ->and($found?->fileSha256)->toBe($hash)
        ->and($found?->withStroke)->toBeTrue()
        ->and($found?->onTablet)->toBeTrue()
        ->and($found?->unsignedUrl)->toBe(route('portal.telework.show', 'acme'))
        ->and($found?->returnUrl)->toBe(route('portal.telework.show', 'acme'));
});

it('hands out a document written with questions by its sections', function (): void {
    $document = TeleworkDocument::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'kind' => DocumentKind::Policy, 'path' => null, 'body' => [['key' => 'a', 'heading' => 'Objetivo', 'text' => 'Cuidar a quien teletrabaja.'], ['key' => 'b', 'heading' => 'Alcance', 'text' => 'Todo el personal.']], 'template_version' => '1']);
    resolve(RequestAcknowledgements::class)->handle([$document->id]);

    $found = documentSource()->find('telework.document', $document->id, Signer::person($this->ana->id));

    expect($found?->fileSha256)->toBeNull()
        ->and($found?->text)->toContain("Objetivo\nCuidar a quien teletrabaja.\n\nAlcance\nTodo el personal.");
});

it('a person signs a document from their phone: the acta and the acknowledgement go together', function (): void {
    $document = teleworkPdf();
    $phone = PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);
    Log::spy();

    PortalSigning::sign($this->ana, $slug, 'telework.document', $document->id, $phone)->assertOk();

    $acta = Signature::query()->sole();
    $request = Acknowledgement::query()->sole();
    expect($acta->kind)->toBe('telework.document')
        ->and($acta->reference)->toBe($document->id)
        ->and($acta->file_sha256)->toBe(hash('sha256', TELEWORK_PDF))
        ->and($request->signature_id)->toBe($acta->id)
        ->and($request->channel)->toBe(AckChannel::Portal)
        ->and($request->ip)->toBeNull()
        ->and($request->acknowledged_at?->toIso8601String())->toBe('2026-05-04T15:30:00+00:00');
    Log::shouldHaveReceived('info')->with('telework.acknowledged', ['document_id' => $document->id, 'employee_id' => $this->ana->id, 'channel' => 'portal', 'signature_id' => $acta->id])->once();
    expect(documentSource()->pendingFor(Signer::person($this->ana->id)))->toBe([]);
});

it('a person signs a document at the center\'s tablet', function (): void {
    teleworkPdf();

    $result = PortalSigning::atTablet($this->ana, documentSource());

    expect($result->status)->toBe('signed')
        ->and(Acknowledgement::query()->sole()->signature_id)->toBe($result->signatureId);
});

it('a Comisión member signs a document in the panel', function (): void {
    $cora = seatedDocumentReader();
    $document = teleworkPdf(DocumentKind::RiskInformation);
    $this->actingAs($cora);

    expect(documentSource()->find('telework.document', $document->id, Signer::account($cora->id))?->onTablet)->toBeFalse()
        ->and(documentSource()->pendingFor(Signer::account($cora->id)))->toHaveCount(1);
    $this->post(route('tenant.telework.documents.acknowledge', ['acme', $document->id]))->assertRedirect(PanelSigning::urls('acme', 'telework.document', $document->id)['show']);
    expect(Acknowledgement::query()->where('user_id', $cora->id)->sole()->acknowledged_at)->toBeNull();

    PanelSigning::sign($cora, 'acme', 'telework.document', $document->id)->assertOk();

    $request = Acknowledgement::query()->where('user_id', $cora->id)->sole();
    expect($request->signature_id)->toBe(Signature::query()->sole()->id)
        ->and($request->channel)->toBe(AckChannel::Panel)
        ->and($request->acknowledged_at)->not->toBeNull();
    $this->post(route('tenant.telework.documents.acknowledge', ['acme', $document->id]))->assertSessionHasErrors('document');
});

it('asks it only of whom it was asked, while the version is in force and NOM-037 is in use', function (string $case): void {
    $document = teleworkPdf();
    $reference = $document->id;
    $signer = Signer::person($this->ana->id);
    $answer = [];
    match ($case) {
        'another person' => $signer = Signer::person(EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id])->id),
        'an account' => $signer = Signer::account($this->hr->id),
        'an answer' => $answer = ['received' => '1'],
        'an uppercase reference' => $reference = strtoupper($reference),
        'a newer version' => teleworkPdf(),
        'acknowledged' => Acknowledgement::query()->update(['acknowledged_at' => now(), 'channel' => 'portal']),
        'the person left' => $this->ana->forceFill(['deactivated_at' => now()])->save(),
        'the file missing' => Storage::disk(config()->string('filesystems.telework_files'))->delete((string) $document->path),
        'NOM-037 stopped' => resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone'))),
        'another company' => $reference = TeleworkDocument::factory()->create()->id,
    };

    expect(documentSource()->find('telework.document', $reference, $signer, $answer))->toBeNull();
})->with(['another person', 'an account', 'an answer', 'an uppercase reference', 'a newer version', 'acknowledged', 'the person left', 'the file missing', 'NOM-037 stopped', 'another company']);

it('asks a Comisión member only while they sit on the center\'s Comisión', function (): void {
    $cora = seatedDocumentReader();
    $document = teleworkPdf(DocumentKind::RiskInformation);
    CommitteeAssignment::query()->where('user_id', $cora->id)->delete();
    $this->actingAs($cora);

    expect(documentSource()->find('telework.document', $document->id, Signer::account($cora->id)))->toBeNull()
        ->and(documentSource()->pendingFor(Signer::account($cora->id)))->toBe([]);
});

it('lets a person without a key confirm without a signature, and sends one with a key to sign', function (): void {
    $document = teleworkPdf();
    $beto = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    resolve(RequestAcknowledgements::class)->handle([$document->id]);
    PortalSigning::phone($this->ana);

    $slug = asPerson($this->ana->id);
    $this->get(route('portal.telework.show', $slug))->assertInertia(fn (Assert $page) => $page
        ->where('hasKey', true)->where('pending.documents.0.signUrl', PortalSigning::urls('acme', 'telework.document', $document->id)['show']));
    $this->post(route('portal.documents.acknowledge', [$slug, $document->id]))->assertStatus(409);
    expect(Acknowledgement::query()->where('employee_id', $this->ana->id)->sole()->acknowledged_at)->toBeNull();

    $slug = asPerson($beto->id);
    $this->get(route('portal.telework.show', $slug))->assertInertia(fn (Assert $page) => $page->where('hasKey', false));
    $this->post(route('portal.documents.acknowledge', [$slug, $document->id]))->assertRedirect(route('portal.telework.show', $slug));
    expect(Acknowledgement::query()->where('employee_id', $beto->id)->sole()->signature_id)->toBeNull();
});

it('a signed document version\'s file cannot be deleted', function (): void {
    $document = teleworkPdf();
    $phone = PortalSigning::phone($this->ana);
    PortalSigning::sign($this->ana, asPerson($this->ana->id), 'telework.document', $document->id, $phone)->assertOk();
    $this->actingAs($this->hr);

    // A version is never replaced nor deleted: its file has no route to delete or overwrite it, so the acta's hash holds.
    $this->delete(route('tenant.telework.documents.file', ['acme', $document->id]))->assertStatus(405);
    $this->put(route('tenant.telework.documents.file', ['acme', $document->id]))->assertStatus(405);

    expect(Storage::disk(config()->string('filesystems.telework_files'))->get((string) $document->path))->toBe(TELEWORK_PDF)
        ->and(Signature::query()->sole()->file_sha256)->toBe(hash('sha256', TELEWORK_PDF));
});

it('prints a Comisión member\'s acta only to an account that may see its center', function (): void {
    $cora = seatedDocumentReader();
    $document = teleworkPdf(DocumentKind::RiskInformation);
    PanelSigning::sign($cora, 'acme', 'telework.document', $document->id)->assertOk();
    $acta = Signature::query()->sole();
    $other = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id, 'user_id' => $other->id]);

    $this->actingAs($this->hr)->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertOk();
    $this->actingAs($other)->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertNotFound();
    expect(documentSource()->mayPrint('telework.certificate', $document->id, $this->hr->id))->toBeFalse();
});

it('counts the signatures of the documents by level in the dossier, naming nobody', function (): void {
    $document = teleworkPdf();
    $beto = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'name' => 'Beto Soto']);
    resolve(RequestAcknowledgements::class)->handle([$document->id]);
    $phone = PortalSigning::phone($this->ana);
    PortalSigning::sign($this->ana, asPerson($this->ana->id), 'telework.document', $document->id, $phone)->assertOk();
    resolve(Acknowledge::class)->handle(teleworkPortalOf($beto->id), $document->id, null);
    TeleworkerFactory::new()->active()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id]);
    $this->actingAs($this->hr);

    $this->get(route('tenant.telework.dossier', ['acme', $this->center->id]))->assertInertia(fn (Assert $page) => $page
        ->where('signatures', 'Acuses de documentos: Firmado con su llave: 1 · Confirmación sin firma: 1. Cada acta de firma se verifica con su folio y su código QR.'));
    $this->get(route('tenant.telework.dossier.print', ['acme', $this->center->id]))->assertSee('Acuses de documentos: Firmado con su llave: 1');
    $props = json_encode($this->get(route('tenant.telework.dossier', ['acme', $this->center->id]))->viewData('page')['props'], JSON_THROW_ON_ERROR);
    expect($props)->not->toContain('strokes')->not->toContain(Signature::query()->sole()->verification_code)->not->toContain(SignatureFolio::of(Signature::query()->sole()));
});

it('keeps nothing when the person confirmed in between: the acta goes with the acknowledgement or not at all', function (): void {
    $document = teleworkPdf();
    $phone = PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);
    $begun = PortalSigning::begin($slug, 'telework.document', $document->id)->assertOk()->json();
    resolve(Acknowledge::class)->byEmployee($this->ana->id, $document->id, '203.0.113.9');

    PortalSigning::complete($this->ana, $slug, 'telework.document', $document->id, $phone, $begun)->assertStatus(409);

    $given = Acknowledgement::query()->where('employee_id', $this->ana->id)->sole();
    expect(Signature::query()->count())->toBe(0)
        ->and($given->signature_id)->toBeNull()
        ->and($given->ip)->toBe('203.0.113.9');
});

it('refuses to record an acta once the acknowledgement can no longer take it, and changes nothing', function (string $case): void {
    $document = teleworkPdf();
    $found = documentSource()->find('telework.document', $document->id, Signer::person($this->ana->id)) ?? throw new LogicException('Not handed out.');
    match ($case) {
        'confirmed' => resolve(Acknowledge::class)->byEmployee($this->ana->id, $document->id, '203.0.113.9'),
        'superseded' => teleworkPdf(),
        'no longer asked' => Acknowledgement::query()->where('employee_id', $this->ana->id)->delete(),
    };
    $before = Acknowledgement::query()->where('document_id', $document->id)->where('employee_id', $this->ana->id)->first()?->only(['acknowledged_at', 'ip', 'signature_id']);

    expect(documentSource()->signed($found, Signer::person($this->ana->id), '00000000-0000-4000-8000-000000000001'))->toBeFalse()
        ->and(Acknowledgement::query()->where('document_id', $document->id)->where('employee_id', $this->ana->id)->first()?->only(['acknowledged_at', 'ip', 'signature_id']))->toEqual($before);
})->with(['confirmed', 'superseded', 'no longer asked']);

/** An active teleworker of the center named `$name`. */
function documentTeleworker(string $name): App\Modules\Organization\Models\Employee
{
    $person = EmployeeFactory::new()->create(['tenant_id' => test()->tenant->id, 'work_center_id' => test()->center->id, 'name' => $name]);
    TeleworkerFactory::new()->active()->create(['tenant_id' => test()->tenant->id, 'employee_id' => $person->id, 'work_center_id' => test()->center->id]);

    return $person;
}

it('shows RH how each one confirmed: an acta by its level and folio, with the link to print it', function (): void {
    TeleworkerFactory::new()->active()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id]);
    $bea = documentTeleworker('Bea Soto');
    $cleo = documentTeleworker('Cleo Paz');
    $cora = seatedDocumentReader();
    $document = teleworkPdf(DocumentKind::RiskInformation);
    PortalSigning::sign($this->ana, asPerson($this->ana->id), 'telework.document', $document->id, PortalSigning::phone($this->ana))->assertOk();
    PanelSigning::sign($cora, 'acme', 'telework.document', $document->id)->assertOk();
    resolve(Acknowledge::class)->byEmployee($bea->id, $document->id, null);
    resolve(App\Modules\Telework\Actions\RecordManualAcknowledgements::class)->handle($document->id, [$cleo->id], CarbonImmutable::parse('2026-05-04'), 'Hoja', $this->hr->id);
    $anaActa = Signature::query()->where('signer_employee_id', $this->ana->id)->sole();
    $coraActa = Signature::query()->where('signer_user_id', $cora->id)->sole();

    $this->actingAs($this->hr)->get(route('tenant.telework.documents.acknowledgements.index', ['acme', $document->id]))->assertInertia(fn (Assert $page) => $page
        ->where('people.data.0.name', 'Ana Ruiz')
        ->where('people.data.0.channelLabel', 'Firmado con su llave · folio '.SignatureFolio::of($anaActa))
        ->where('people.data.0.actaUrl', route('tenant.signatures.print', ['acme', $anaActa->id]))
        ->where('people.data.1.channelLabel', 'Portal')
        ->where('people.data.1.actaUrl', null)
        ->where('people.data.2.channelLabel', 'En papel')
        ->where('people.data.2.actaUrl', null)
        ->where('committee.0.channelLabel', 'Firmado con su llave · folio '.SignatureFolio::of($coraActa))
        ->where('committee.0.actaUrl', route('tenant.signatures.print', ['acme', $coraActa->id])));
    $this->get(route('tenant.signatures.print', ['acme', $anaActa->id]))->assertOk();
    $this->actingAs($cora)->get(route('tenant.signatures.print', ['acme', $anaActa->id]))->assertOk();
});

it('reads every acta of the acknowledgements page at once, however many were signed', function (): void {
    $queries = function (TeleworkDocument $document): int {
        $count = 0;
        Illuminate\Support\Facades\DB::listen(function () use (&$count): void {
            $count++;
        });
        $this->actingAs($this->hr)->get(route('tenant.telework.documents.acknowledgements.index', ['acme', $document->id]))->assertOk();

        return $count;
    };
    $bea = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    $cleo = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    $document = teleworkPdf();
    PortalSigning::sign($this->ana, asPerson($this->ana->id), 'telework.document', $document->id, PortalSigning::phone($this->ana))->assertOk();
    $queries($document); // the first visit also warms what every request after it reuses
    $once = $queries($document);
    foreach ([$bea, $cleo] as $person) {
        PortalSigning::sign($person, asPerson($person->id), 'telework.document', $document->id, PortalSigning::phone($person))->assertOk();
    }

    expect($queries($document))->toBe($once);
});

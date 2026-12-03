<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Onboarding\Actions\ReviewDocument;
use App\Modules\Onboarding\Actions\SaveRequirement;
use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Jobs\SendDocumentRejected;
use App\Modules\Onboarding\Models\DocumentRequirement;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Notifications\DocumentRejected;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Onboarding\DocumentRequirementFactory;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

mutates(ReviewDocument::class, SaveRequirement::class, SendDocumentRejected::class);

// «Ingresos» and «Expediente» (design §7): RH follows each new person's file and accepts or rejects, with its reason, each
// document they hand in; the person learns why by email, in «usted», and hands in another.

beforeEach(function (): void {
    $this->travelTo('2026-11-27 18:00:00');
    Notification::fake();
    Storage::fake(config()->string('filesystems.onboarding_files'));
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    $this->center = WorkCenter::factory()->for($this->a)->create(['name' => 'CEDIS Escobedo']);
    $this->person = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id, 'name' => 'Gerardo Treviño Flores', 'email' => 'gerardo@example.com', 'job_title' => 'Técnico de mantenimiento', 'hired_on' => '2026-12-01',
        // As a hire arrives: without gender until their CURP, and without an area when the vacancy gave none.
        'gender' => null, 'area_id' => null]);
    $this->file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id, 'status' => FileStatus::Review]);
    $this->uploaded = OnboardingDocumentFactory::new()->uploaded()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'Comprobante de domicilio', 'position' => 0]);
    Storage::disk(config()->string('filesystems.onboarding_files'))->put((string) $this->uploaded->path, '%PDF-1.7 recibo de luz');
});

// Since Task 28 (design §7: the person acknowledges their contract in «Mi ingreso»), every required document accepted is
// not the end: the file waits for that acknowledgement (EmploymentContractTest: «the acknowledged contract completes a
// file…»), and «Mi ingreso» stays open for it.
it('accepting a document leaves it accepted, and the file waiting for the contract once every required one is', function (): void {
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'Aviso de retención Infonavit', 'required' => false, 'position' => 1]);

    $this->post(route('tenant.onboarding.documents.accept', [$this->a, $this->uploaded->id]))->assertSessionHasNoErrors()->assertRedirect();

    expect($this->uploaded->refresh()->status)->toBe(DocumentStatus::Accepted)
        ->and($this->uploaded->reviewed_by_user_id)->toBe($this->owner->id)
        ->and($this->file->refresh()->status)->toBe(FileStatus::Collecting)
        ->and($this->file->completed_at)->toBeNull();
    Notification::assertNothingSent();
});

it('keeps the file collecting while a required document is still owed', function (): void {
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'CURP', 'position' => 1]);

    $this->post(route('tenant.onboarding.documents.accept', [$this->a, $this->uploaded->id]))->assertSessionHasNoErrors();

    expect($this->file->refresh()->status)->toBe(FileStatus::Collecting);
});

it('rejecting a document needs a reason and emails the person', function (): void {
    $reject = fn (array $data) => $this->post(route('tenant.onboarding.documents.reject', [$this->a, $this->uploaded->id]), $data);

    $reject([])->assertSessionHasErrors(['reason']);
    $reject(['reason' => 'ugly'])->assertSessionHasErrors(['reason']);
    $reject(['reason' => 'other', 'note' => str_repeat('a', 501)])->assertSessionHasErrors(['note']);
    expect($this->uploaded->refresh()->status)->toBe(DocumentStatus::Uploaded);

    $reject(['reason' => 'illegible', 'note' => 'La foto salió borrosa: no se ve la dirección completa.'])->assertSessionHasNoErrors();

    expect($this->uploaded->refresh()->status)->toBe(DocumentStatus::Rejected)
        ->and($this->uploaded->rejection_reason?->value)->toBe('illegible')
        ->and($this->uploaded->rejection_note)->toBe('La foto salió borrosa: no se ve la dirección completa.')
        ->and($this->file->refresh()->status)->toBe(FileStatus::Collecting);

    Notification::assertSentOnDemand(DocumentRejected::class, function (DocumentRejected $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $html = (string) $mail->toMail($notifiable)->render();

        return $notifiable->routes['mail'] === 'gerardo@example.com'
            && str_contains($html, 'Hola, Gerardo Treviño Flores')
            && str_contains($html, 'Comprobante de domicilio')
            && str_contains($html, 'Motivo: No se lee.')
            && str_contains($html, 'La foto salió borrosa')
            && str_contains($html, 'Entre a su portal')
            && str_contains($html, route('worker.home', 'acme'))
            && str_contains($html, 'Aceros del Norte');
    });
});

it('sends the rejection with the tries of an email job, and nothing to someone without an email', function (): void {
    $job = new SendDocumentRejected($this->a->id, $this->uploaded->id);
    expect($job->tries)->toBe(3)->and($job->backoff)->toBe([60, 300]);

    $this->person->update(['email' => null]);
    $this->post(route('tenant.onboarding.documents.reject', [$this->a, $this->uploaded->id]), ['reason' => 'expired'])->assertSessionHasNoErrors();

    expect($this->uploaded->refresh()->status)->toBe(DocumentStatus::Rejected);
    Notification::assertNothingSent();
});

it('reviews only a document waiting for review', function (Closure $state): void {
    $document = $state(OnboardingDocumentFactory::new())->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id]);
    $before = $document->status;

    $this->post(route('tenant.onboarding.documents.accept', [$this->a, $document->id]))->assertSessionHasErrors(['document']);
    $this->post(route('tenant.onboarding.documents.reject', [$this->a, $document->id]), ['reason' => 'wrong'])->assertSessionHasErrors(['document']);

    expect($document->refresh()->status)->toBe($before);
    Notification::assertNothingSent();
})->with([
    'accepted' => fn (OnboardingDocumentFactory $factory): OnboardingDocumentFactory => $factory->accepted(),
    'rejected' => fn (OnboardingDocumentFactory $factory): OnboardingDocumentFactory => $factory->rejected(),
    'not handed in' => fn (OnboardingDocumentFactory $factory): OnboardingDocumentFactory => $factory,
]);

it('logs the review with ids and the reason, never the note', function (): void {
    Log::spy();

    $this->post(route('tenant.onboarding.documents.reject', [$this->a, $this->uploaded->id]), ['reason' => 'other', 'note' => 'Falta la segunda página'])->assertSessionHasNoErrors();

    Log::shouldHaveReceived('info')->withArgs(fn (string $event, array $context = []): bool => $event === 'onboarding.document_rejected'
        && $context === ['document_id' => $this->uploaded->id, 'file_id' => $this->file->id, 'reason' => 'other', 'by' => $this->owner->id])->once();
});

it('opens a document for whoever reviews them, and leaves it in the audit trail', function (): void {
    $response = $this->get(route('tenant.onboarding.documents.file', [$this->a, $this->uploaded->id]))->assertOk();

    expect($response->streamedContent())->toBe('%PDF-1.7 recibo de luz')
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and(AuditEntry::query()->where('event', 'onboarding.document_viewed')->sole()->only(['subject_id', 'metadata']))->toBe(['subject_id' => $this->uploaded->id, 'metadata' => ['file_id' => $this->file->id]]);

    $pending = OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id]);
    $this->get(route('tenant.onboarding.documents.file', [$this->a, $pending->id]))->assertNotFound();
});

it('lets the app, and only the app, show a PDF of Ingreso inside a frame', function (): void {
    $response = $this->get(route('tenant.onboarding.documents.file', [$this->a, $this->uploaded->id]))->assertOk();

    expect($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")->not->toContain("frame-ancestors 'none'");
});

it('keeps everything else closed to frames: a photo of Ingreso, the file page, a document that is not there', function (): void {
    $this->uploaded->forceFill(['mime' => 'image/jpeg'])->save();

    foreach ([
        $this->get(route('tenant.onboarding.documents.file', [$this->a, $this->uploaded->id]))->assertOk(),
        $this->get(route('tenant.onboarding.files.show', [$this->a, $this->file->id]))->assertOk(),
        $this->get(route('tenant.onboarding.documents.file', [$this->a, (string) Illuminate\Support\Str::uuid()]))->assertNotFound(),
    ] as $response) {
        expect($response->headers->get('X-Frame-Options'))->toBe('DENY')
            ->and($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'");
    }
});

it('says how each document can be shown, from the type it was kept with and never its name', function (?string $mime, ?string $preview): void {
    $this->uploaded->forceFill(['mime' => $mime, 'original_name' => 'foto.jpg'])->save();

    $this->get(route('tenant.onboarding.files.show', [$this->a, $this->file->id]))->assertInertia(fn (Assert $page) => $page->where('documents.0.preview', $preview));
})->with([
    'a photo' => ['image/jpeg', 'image'],
    'a PNG' => ['image/png', 'image'],
    'a PDF' => ['application/pdf', 'pdf'],
    'a DOCX CV' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', null],
]);

it('lets a viewer follow the files, never open a document nor review it', function (): void {
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));

    $this->get(route('tenant.onboarding.index', $this->a))->assertOk();
    $this->get(route('tenant.onboarding.files.show', [$this->a, $this->file->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canReview', false));
    $this->get(route('tenant.onboarding.documents.file', [$this->a, $this->uploaded->id]))->assertForbidden();
    $this->post(route('tenant.onboarding.documents.accept', [$this->a, $this->uploaded->id]))->assertForbidden();
    $this->post(route('tenant.onboarding.documents.reject', [$this->a, $this->uploaded->id]), ['reason' => 'expired'])->assertForbidden();

    expect($this->uploaded->refresh()->status)->toBe(DocumentStatus::Uploaded);
});

it('B cannot see A\'s file (404)', function (): void {
    $b = Tenant::factory()->create();
    $this->actingAs(memberOf($b, TenantRole::Owner));
    workIn($b);

    $this->get(route('tenant.onboarding.files.show', [$b, $this->file->id]))->assertNotFound();
    $this->get(route('tenant.onboarding.documents.file', [$b, $this->uploaded->id]))->assertNotFound();
    $this->post(route('tenant.onboarding.documents.accept', [$b, $this->uploaded->id]))->assertNotFound();
    $this->post(route('tenant.onboarding.documents.reject', [$b, $this->uploaded->id]), ['reason' => 'expired'])->assertNotFound();
    $this->get(route('tenant.onboarding.index', $b))->assertInertia(fn (Assert $page) => $page->where('files.total', 0));

    expect($this->uploaded->refresh()->status)->toBe(DocumentStatus::Uploaded);
});

it('shows the file with its documents and progress, never what a document holds', function (): void {
    OnboardingDocumentFactory::new()->accepted()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'CURP', 'position' => 1, 'original_name' => 'curp.pdf']);
    OnboardingDocumentFactory::new()->rejected()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'Acta de nacimiento', 'position' => 2, 'rejection_note' => 'Está cortada']);
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'Aviso de retención Infonavit', 'required' => false, 'position' => 3]);

    $response = $this->get(route('tenant.onboarding.files.show', [$this->a, $this->file->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('onboarding/file')
        ->where('file.person', ['name' => 'Gerardo Treviño Flores', 'jobTitle' => 'Técnico de mantenimiento', 'center' => 'CEDIS Escobedo'])
        ->where('file.startsOn', '2026-12-01')
        ->where('file.status', 'review')
        ->where('file.progress', ['done' => 1, 'total' => 3, 'toReview' => 1])
        ->where('canReview', true)
        ->has('documents', 4)
        ->where('documents.0', ['id' => $this->uploaded->id, 'name' => 'Comprobante de domicilio', 'required' => true, 'status' => 'uploaded', 'fileName' => 'recibo-luz.pdf', 'preview' => 'pdf', 'uploadedAt' => '2026-11-27T18:00:00+00:00', 'rejection' => null])
        ->where('documents.2.rejection', ['reason' => 'No se lee', 'note' => 'Está cortada'])
        ->where('documents.3.fileName', null));

    expect($response->getContent())->not->toContain('recibo de luz')->not->toContain((string) $this->uploaded->path);
});

it('tells RH when the person says the gender of their CURP is wrong, and only then', function (?bool $confirmed, bool $disputed): void {
    if ($confirmed !== null) {
        App\Modules\Onboarding\Models\EmploymentContract::factory()->create(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'gender_confirmed' => $confirmed]);
    }

    $this->get(route('tenant.onboarding.files.show', [$this->a, $this->file->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('genderDisputed', $disputed)->etc());
})->with([
    'said no' => [false, true],
    'said yes' => [true, false],
    'not answered' => [null, false],
]);

it('list paginated with progress and missing counts in fixed queries', function (): void {
    $this->get(route('tenant.onboarding.index', $this->a))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('onboarding/index')
        ->where('files.data.0', [
            'id' => $this->file->id, 'person' => ['name' => 'Gerardo Treviño Flores', 'jobTitle' => 'Técnico de mantenimiento', 'center' => 'CEDIS Escobedo'],
            'startsOn' => '2026-12-01', 'status' => 'review', 'progress' => ['done' => 0, 'total' => 1, 'toReview' => 1],
            'next' => ['kind' => 'review', 'documents' => ['Comprobante de domicilio'], 'more' => 0],
        ])
        ->where('counts', ['review' => 1, 'collecting' => 0, 'complete' => 0, 'cancelled' => 0, 'all' => 1])
        ->where('toReview', 1));

    DB::enableQueryLog();
    $this->get(route('tenant.onboarding.index', $this->a))->assertOk();
    $forOne = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Opened later: the newest come first.
    $this->travel(1)->minutes();

    foreach (range(1, 4) as $n) {
        $file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => WorkCenter::factory()->for($this->a)->create()->id])->id]);
        OnboardingDocumentFactory::new()->count(5)->sequence(fn ($sequence) => ['name' => "Documento {$sequence->index}", 'position' => $sequence->index])->create(['tenant_id' => $this->a->id, 'onboarding_file_id' => $file->id]);
    }

    $this->expectsDatabaseQueryCount($forOne);
    $this->get(route('tenant.onboarding.index', $this->a))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('files.data', 5)
        ->where('files.data.0.next', ['kind' => 'missing', 'documents' => ['Documento 0', 'Documento 1', 'Documento 2'], 'more' => 2])
        ->where('counts.collecting', 4));
});

it('narrows the list by tab and by the person\'s name', function (): void {
    OnboardingFileFactory::new()->complete()->createOne(['tenant_id' => $this->a->id, 'employee_id' => Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Karla Ibarra Muñiz'])->id]);

    $this->get(route('tenant.onboarding.index', [$this->a, 'tab' => 'complete']))->assertInertia(fn (Assert $page) => $page->where('tab', 'complete')->has('files.data', 1)->where('files.data.0.person.name', 'Karla Ibarra Muñiz'));
    $this->get(route('tenant.onboarding.index', [$this->a, 'q' => 'treviño']))->assertInertia(fn (Assert $page) => $page->where('filters.q', 'treviño')->has('files.data', 1)->where('files.data.0.person.name', 'Gerardo Treviño Flores'));
    $this->get(route('tenant.onboarding.index', [$this->a, 'tab' => 'nonsense']))->assertInertia(fn (Assert $page) => $page->where('tab', 'all')->has('files.data', 2));
});

it('opens a file by hand for a person of the company, and refuses anyone else', function (): void {
    // A person of a union's roster: no center, so nothing opened their file on its own.
    $union = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Ana Sofía Cantú', 'work_center_id' => null, 'gender' => null, 'area_id' => null]);
    DocumentRequirementFactory::new()->createOne(['tenant_id' => $this->a->id, 'name' => 'CURP']);

    $this->post(route('tenant.onboarding.files.store', $this->a), ['employee_id' => Employee::factory()->create()->id])->assertSessionHasErrors(['employee_id']);
    $this->post(route('tenant.onboarding.files.store', $this->a), ['employee_id' => 'nope'])->assertSessionHasErrors(['employee_id']);

    $response = $this->post(route('tenant.onboarding.files.store', $this->a), ['employee_id' => $union->id])->assertSessionHasNoErrors();
    $file = OnboardingFile::query()->where('employee_id', $union->id)->sole();

    $response->assertRedirect(route('tenant.onboarding.files.show', [$this->a, $file->id]));
    expect($file->opened_by_user_id)->toBe($this->owner->id)
        ->and(OnboardingDocument::query()->where('onboarding_file_id', $file->id)->pluck('name')->all())->toBe(['CURP']);

    $this->actingAs(memberOf($this->a, TenantRole::Viewer));
    $this->post(route('tenant.onboarding.files.store', $this->a), ['employee_id' => $union->id])->assertForbidden();
});

it('offers, to open by hand, the active people of the company by name', function (): void {
    Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Ana Sofía Cantú', 'gender' => null]);
    Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'name' => 'Ana Baja']);

    $this->getJson(route('tenant.onboarding.employees', [$this->a, 'q' => 'ana']))->assertOk()->assertJsonCount(1)->assertJsonPath('0.label', 'Ana Sofía Cantú');
});

it('a requirement named «Certificado de no embarazo» is refused', function (string $name): void {
    $this->post(route('tenant.onboarding.settings.requirements.store', $this->a), ['name' => $name, 'required' => true])
        ->assertSessionHasErrors(['name' => 'La ley prohíbe pedir certificados de no embarazo, pruebas de VIH o datos de salud reproductiva para contratar (LFT, art. 133, fr. XIV).']);

    expect(DocumentRequirement::query()->count())->toBe(0);
})->with([
    'Certificado de no embarazo', 'CERTIFICADO DE NO EMBARAZO', 'certificado de no-embarazo', 'Constancia de no gravidez', 'Prueba de embarazada',
    'Prueba de VIH', 'prueba vih/sida', 'Examen de VIH', 'HIV test', 'Estudio de salud reproductiva', 'Prueba de gestación', 'Prueba de gestacion',
    'Método anticonceptivo', 'Prueba de embárazo', 'Prueba de SIDA', 'Prueba de inmunodeficiencia', 'Estudio de fertilidad',
    'Constancia de esterilización', 'Control prenatal', 'Examen ginecológico',
]);

it('keeps the catalog for whoever configures it: adds, renames, makes optional and archives', function (): void {
    $this->post(route('tenant.onboarding.settings.requirements.store', $this->a), ['name' => '  Carta de recomendación  ', 'required' => false])->assertSessionHasNoErrors();
    $requirement = DocumentRequirement::query()->where('name', 'Carta de recomendación')->sole();
    expect($requirement->required)->toBeFalse()->and($requirement->archived_at)->toBeNull();

    $this->post(route('tenant.onboarding.settings.requirements.store', $this->a), ['name' => 'CARTA DE RECOMENDACIÓN', 'required' => true])->assertSessionHasErrors(['name' => 'Ese documento ya está en el catálogo.']);
    $this->post(route('tenant.onboarding.settings.requirements.store', $this->a), ['name' => '', 'required' => true])->assertSessionHasErrors(['name']);

    $this->put(route('tenant.onboarding.settings.requirements.update', [$this->a, $requirement->id]), ['name' => 'Carta de recomendación laboral', 'required' => true, 'active' => false])->assertSessionHasNoErrors();
    expect($requirement->refresh()->name)->toBe('Carta de recomendación laboral')
        ->and($requirement->required)->toBeTrue()
        ->and($requirement->archived_at?->toIso8601String())->toBe('2026-11-27T18:00:00+00:00');

    $this->put(route('tenant.onboarding.settings.requirements.update', [$this->a, $requirement->id]), ['name' => 'Carta de recomendación laboral', 'required' => true, 'active' => true])->assertSessionHasNoErrors();
    expect($requirement->refresh()->archived_at)->toBeNull();

    $this->put(route('tenant.onboarding.settings.requirements.update', [$this->a, $requirement->id]), ['name' => 'Prueba de VIH', 'required' => true, 'active' => true])->assertSessionHasErrors(['name']);
    expect($requirement->refresh()->name)->toBe('Carta de recomendación laboral');
});

it('shows the catalog to whoever sees onboarding, seeded the first time, and lets only whoever configures it change it', function (): void {
    $this->actingAs($viewer = memberOf($this->a, TenantRole::Viewer));

    $this->get(route('tenant.onboarding.settings.show', $this->a))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('onboarding/settings')
        ->where('canManage', false)
        ->where('requirements.total', 8)
        ->where('requirements.data.0', ['id' => DocumentRequirement::query()->where('name', 'Identificación oficial (INE)')->value('id'), 'name' => 'Identificación oficial (INE)', 'required' => true, 'active' => true]));

    $this->post(route('tenant.onboarding.settings.requirements.store', $this->a), ['name' => 'Carta', 'required' => true])->assertForbidden();
    $other = DocumentRequirementFactory::new()->createOne(['tenant_id' => Tenant::factory()->create()->id]);
    $this->actingAs($this->owner);
    $this->put(route('tenant.onboarding.settings.requirements.update', [$this->a, $other->id]), ['name' => 'X', 'required' => true, 'active' => true])->assertNotFound();
});

it('dates the file by the first day of the offer the person accepted, and says when someone who already worked here changes position', function (): void {
    $this->person->update(['hired_on' => '2026-05-02']);
    app()->instance(App\Modules\Recruitment\Contracts\HiredOffers::class, new readonly class implements App\Modules\Recruitment\Contracts\HiredOffers
    {
        public function forEmployee(string $employeeId): App\Modules\Recruitment\Data\HiredOfferData
        {
            return new App\Modules\Recruitment\Data\HiredOfferData('Supervisor de turno', '00000000-0000-4000-8000-000000000000', 2_000_000, 'MONTH', Carbon\CarbonImmutable::parse('2026-11-21'), 'indefinite', 30, null, false, null, null, null);
        }
    });

    $this->get(route('tenant.onboarding.files.show', [$this->a, $this->file->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('file.startsOn', '2026-11-21')
        ->where('file.started', true)
        ->where('file.move', true));
});

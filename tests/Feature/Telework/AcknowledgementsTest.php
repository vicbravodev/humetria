<?php

declare(strict_types=1);

use App\Modules\Organization\Events\EmployeeCreated;
use App\Modules\Organization\Events\EmployeeMoved;
use App\Modules\Organization\Events\EmployeeReactivated;
use App\Modules\Organization\Models\Employee;
use App\Modules\Telework\Actions\Acknowledge;
use App\Modules\Telework\Actions\PublishDocument;
use App\Modules\Telework\Actions\RequestAcknowledgements;
use App\Modules\Telework\Data\PendingDocument;
use App\Modules\Telework\Data\PortalPendingData;
use App\Modules\Telework\Enums\AckChannel;
use App\Modules\Telework\Enums\DocumentKind;
use App\Modules\Telework\Enums\Section;
use App\Modules\Telework\Jobs\SendPortalReminder;
use App\Modules\Telework\Listeners\RequestOnPublication;
use App\Modules\Telework\Listeners\RequestPolicyFromNewStaff;
use App\Modules\Telework\Models\Acknowledgement;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Telework\Models\TeleworkDocument;
use App\Modules\Telework\Notifications\DocumentsToConfirm;
use App\Modules\Telework\Notifications\PortalReminder;
use App\Modules\Telework\Support\TeleworkWorkerSection;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Telework\ChecklistApplicationFactory;
use Database\Factories\Telework\EquipmentItemFactory;
use Database\Factories\Telework\EvidenceRequestFactory;
use Database\Factories\Telework\TeleworkerFactory;
use Database\Factories\Telework\VisitAuthorizationFactory;
use Database\Factories\Telework\WorkplaceFactory;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

mutates(RequestAcknowledgements::class, RequestOnPublication::class, RequestPolicyFromNewStaff::class, Acknowledge::class, SendPortalReminder::class, TeleworkWorkerSection::class);

beforeEach(function (): void {
    Storage::fake(config()->string('filesystems.telework_files'));
    $this->tenant = Tenant::factory()->create();
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->center = WorkCenter::factory()->for($this->tenant)->create();
    $this->other = WorkCenter::factory()->for($this->tenant)->create();
    workIn($this->tenant);
});

function staffer(WorkCenter $center, array $state = []): Employee
{
    return EmployeeFactory::new()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, ...$state]);
}

/** @return list<TeleworkDocument> */
function publishDocument(DocumentKind $kind, WorkCenter ...$centers): array
{
    $path = tempnam(sys_get_temp_dir(), 'doc');
    file_put_contents($path, "%PDF-1.4\n%%EOF\n");

    $documents = resolve(PublishDocument::class)->handle($kind, $path, array_map(fn (WorkCenter $center): string => $center->id, $centers), [], test()->hr->id);
    // The requests are made by a queued listener: asked again here, so a faked queue sees them too (a second ask is a no-op).
    resolve(RequestAcknowledgements::class)->handle(array_map(fn (TeleworkDocument $document): string => $document->id, $documents));

    return $documents;
}

it('asks every active employee of the center to acknowledge a published policy', function (): void {
    Queue::fake();
    $ana = staffer($this->center);
    $bea = staffer($this->center, ['email' => null]);
    staffer($this->center, ['deactivated_at' => now()]);
    staffer($this->other);

    [$document] = publishDocument(DocumentKind::Policy, $this->center);

    $requests = Acknowledgement::query()->where('document_id', $document->id)->get();
    expect($requests->pluck('employee_id')->sort()->values()->all())->toBe(collect([$ana->id, $bea->id])->sort()->values()->all())
        ->and($requests->every(fn (Acknowledgement $request): bool => $request->acknowledged_at === null && $request->user_id === null && $request->channel === null))->toBeTrue();
    Queue::assertPushed(SendPortalReminder::class, 1);
    Queue::assertPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->tenantId === $this->tenant->id && $job->employeeId === $ana->id && $job->userId === null);
});

it('asks nothing for the other kinds', function (): void {
    staffer($this->center);

    publishDocument(DocumentKind::Reversibility, $this->center);

    expect(Acknowledgement::query()->count())->toBe(0);
});

it('asks the roster and the committee for risk information', function (): void {
    Queue::fake();
    $onRoster = TeleworkerFactory::new()->active()->create(['tenant_id' => $this->tenant->id, 'employee_id' => staffer($this->center)->id]);
    TeleworkerFactory::new()->create(['tenant_id' => $this->tenant->id, 'employee_id' => staffer($this->center)->id]);
    staffer($this->center);
    $cora = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'user_id' => $cora->id]);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->other->id, 'user_id' => $cora->id]);

    [$document] = publishDocument(DocumentKind::RiskInformation, $this->center);

    $requests = Acknowledgement::query()->where('document_id', $document->id)->get();
    expect($requests)->toHaveCount(2)
        ->and($requests->pluck('employee_id')->filter()->values()->all())->toBe([$onRoster->employee_id])
        ->and($requests->pluck('user_id')->filter()->values()->all())->toBe([$cora->id]);
    Queue::assertPushed(SendPortalReminder::class, 2);
    Queue::assertPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->userId === $cora->id && $job->employeeId === null);
});

it('asks again when a new version is published and keeps the old requests', function (): void {
    $ana = staffer($this->center);
    [$first] = publishDocument(DocumentKind::Policy, $this->center);
    Acknowledgement::query()->where('document_id', $first->id)->update(['channel' => 'portal', 'acknowledged_at' => now()]);

    [$second] = publishDocument(DocumentKind::Policy, $this->center);

    expect(Acknowledgement::query()->where('document_id', $first->id)->where('employee_id', $ana->id)->sole()->acknowledged_at)->not->toBeNull()
        ->and(Acknowledgement::query()->where('document_id', $second->id)->where('employee_id', $ana->id)->sole()->acknowledged_at)->toBeNull();
});

it('does not ask twice for the same version', function (): void {
    Queue::fake();
    staffer($this->center);
    [$document] = publishDocument(DocumentKind::Policy, $this->center);

    expect(resolve(RequestAcknowledgements::class)->handle([$document->id]))->toBe(0)
        ->and(Acknowledgement::query()->count())->toBe(1);
    Queue::assertPushed(SendPortalReminder::class, 1);
});

it('logs telework.acknowledgement_requested with ids and counts only', function (): void {
    Log::spy();
    $ana = staffer($this->center);

    [$document] = publishDocument(DocumentKind::Policy, $this->center);

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []): bool => $message === 'telework.acknowledgement_requested'
        && $context === ['document_ids' => [$document->id], 'employees' => 1, 'users' => 0])->once();
    expect(json_encode(Acknowledgement::query()->get()->toArray(), JSON_THROW_ON_ERROR))->toContain($ana->id);
});

it('mails the employee the address of their telework section, with no credential in it', function (): void {
    Notification::fake();
    $ana = staffer($this->center, ['name' => 'Ana Ruiz']);
    publishDocument(DocumentKind::Policy, $this->center);

    $job = new SendPortalReminder($this->tenant->id, $ana->id, null);
    app()->call($job->handle(...));

    $mail = null;
    Notification::assertSentOnDemand(PortalReminder::class, function (PortalReminder $notification, array $channels, AnonymousNotifiable $notifiable) use (&$mail, $ana): bool {
        $mail = $notification->toMail($notifiable);

        // Board V3-Correos: a document to confirm is «Tiene algo por confirmar».
        return $mail->subject === 'Tiene algo por confirmar' && $mail->actionText === 'Ver y confirmar' && $notifiable->routes['mail'] === $ana->email && $channels === ['mail'];
    });
    expect($mail->actionUrl)->toBe(route('portal.telework.show', $this->tenant->slug))
        ->and(implode("\n", $mail->outroLines))->not->toContain('el anterior deja de funcionar')
        ->and($job)->toBeInstanceOf(ShouldQueueAfterCommit::class);
});

it('mails a Comisión member the link to the documents page', function (): void {
    Notification::fake();
    $cora = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'user_id' => $cora->id]);
    publishDocument(DocumentKind::RiskInformation, $this->center);

    app()->call((new SendPortalReminder($this->tenant->id, null, $cora->id))->handle(...));

    Notification::assertSentOnDemand(DocumentsToConfirm::class, fn (DocumentsToConfirm $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === $cora->email
        && $notification->toMail($notifiable)->actionUrl === route('tenant.telework.documents.index', $this->tenant));
});

it('sends nothing when nothing is pending, the person left or the company is blocked', function (): void {
    Notification::fake();
    Queue::fake();
    $ana = staffer($this->center);
    $job = new SendPortalReminder($this->tenant->id, $ana->id, null);

    app()->call($job->handle(...));
    publishDocument(DocumentKind::Policy, $this->center);
    $ana->forceFill(['deactivated_at' => now()])->save();
    app()->call($job->handle(...));
    $ana->forceFill(['deactivated_at' => null])->save();
    Tenant::query()->whereKey($this->tenant->id)->update(suspension());
    app()->call($job->handle(...));

    Notification::assertNothingSent();
});

it('asks new, reactivated and moved-in staff for the policy in force of their center', function (string $arrival): void {
    publishDocument(DocumentKind::Policy, $this->center);
    [$latest] = publishDocument(DocumentKind::Policy, $this->center);
    [$elsewhere] = publishDocument(DocumentKind::Policy, $this->other);
    Queue::fake();
    $newcomer = staffer($this->center);
    // The listener is queued: run it as the worker would.
    $listener = resolve(RequestPolicyFromNewStaff::class);

    match ($arrival) {
        'created' => $listener->handle(new EmployeeCreated($this->tenant->id, $newcomer->id, $this->center->id)),
        'reactivated' => $listener->handle(new EmployeeReactivated($this->tenant->id, $newcomer->id, $newcomer->work_center_id)),
        'moved' => $listener->handle(new EmployeeMoved($this->tenant->id, $newcomer->id, $this->other->id, $this->center->id)),
    };

    $request = Acknowledgement::query()->sole();
    expect($request->document_id)->toBe($latest->id)->and($request->employee_id)->toBe($newcomer->id)->and($request->document_id)->not->toBe($elsewhere->id);
    Queue::assertPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->employeeId === $newcomer->id);
})->with(['created', 'reactivated', 'moved']);

it('asks newcomers from a queued listener after the commit, so an import of many rows is not held up', function (): void {
    publishDocument(DocumentKind::Policy, $this->center);
    Queue::fake();
    $newcomer = staffer($this->center);

    Event::dispatch(new EmployeeCreated($this->tenant->id, $newcomer->id, $this->center->id));
    Event::dispatch(new EmployeeReactivated($this->tenant->id, $newcomer->id, $newcomer->work_center_id));
    Event::dispatch(new EmployeeMoved($this->tenant->id, $newcomer->id, $this->other->id, $this->center->id));

    Queue::assertPushed(Illuminate\Events\CallQueuedListener::class, fn (Illuminate\Events\CallQueuedListener $job): bool => $job->class === RequestPolicyFromNewStaff::class && $job->data[0]->employeeId === $newcomer->id);
    expect(Queue::pushed(Illuminate\Events\CallQueuedListener::class, fn (Illuminate\Events\CallQueuedListener $job): bool => $job->class === RequestPolicyFromNewStaff::class))->toHaveCount(3);
    expect(is_subclass_of(RequestPolicyFromNewStaff::class, ShouldQueueAfterCommit::class))->toBeTrue()
        ->and(Acknowledgement::query()->where('employee_id', $newcomer->id)->count())->toBe(0);

    // The job enters the company named by the event, whatever company the worker was in.
    workIn(Tenant::factory()->create());
    resolve(RequestPolicyFromNewStaff::class)->handle(new EmployeeCreated($this->tenant->id, $newcomer->id, $this->center->id));
    workIn($this->tenant);
    expect(Acknowledgement::query()->where('employee_id', $newcomer->id)->count())->toBe(1);
});

it('asks a newcomer once even if the arrival is announced twice, and nothing without a policy', function (): void {
    $lonely = staffer($this->other);
    Event::dispatch(new EmployeeCreated($this->tenant->id, $lonely->id, $this->other->id));
    expect(Acknowledgement::query()->count())->toBe(0);

    publishDocument(DocumentKind::Policy, $this->other);
    Acknowledgement::query()->delete();
    Event::dispatch(new EmployeeCreated($this->tenant->id, $lonely->id, $this->other->id));
    Event::dispatch(new EmployeeReactivated($this->tenant->id, $lonely->id, $lonely->work_center_id));

    expect(Acknowledgement::query()->count())->toBe(1);
});

it('asks the risk information when someone joins the roster', function (): void {
    publishDocument(DocumentKind::RiskInformation, $this->center);
    $person = staffer($this->center);
    $period = TeleworkerFactory::new()->active()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id]);

    expect(resolve(RequestAcknowledgements::class)->forEmployee($period->employee_id, $period->work_center_id, DocumentKind::RiskInformation))->toBe(1)
        ->and(Acknowledgement::query()->where('employee_id', $person->id)->count())->toBe(1)
        ->and(resolve(RequestAcknowledgements::class)->forEmployee($person->id, $this->other->id, DocumentKind::RiskInformation))->toBe(0);
});

it('acknowledges from the portal with the time, the address and the channel', function (): void {
    Queue::fake();
    $this->travelTo('2026-05-04 15:30:00');
    $ana = staffer($this->center);
    [$document] = publishDocument(DocumentKind::Policy, $this->center);
    $portal = teleworkPortalOf($ana->id);

    resolve(Acknowledge::class)->handle($portal, $document->id, '203.0.113.9');

    $request = Acknowledgement::query()->sole();
    expect($request->acknowledged_at?->toIso8601String())->toBe('2026-05-04T15:30:00+00:00')
        ->and($request->ip)->toBe('203.0.113.9')
        ->and($request->channel)->toBe(AckChannel::Portal)
        ->and($request->employee_id)->toBe($ana->id);
});

it('acknowledges once: the second time is refused and nothing changes', function (): void {
    Queue::fake();
    $ana = staffer($this->center);
    [$document] = publishDocument(DocumentKind::Policy, $this->center);
    $portal = teleworkPortalOf($ana->id);
    resolve(Acknowledge::class)->handle($portal, $document->id, '203.0.113.9');
    $this->travelTo(now()->addDay());

    expect(fn () => resolve(Acknowledge::class)->handle($portal, $document->id, '198.51.100.1'))->toThrow(ValidationException::class);

    $request = Acknowledgement::query()->sole();
    expect($request->ip)->toBe('203.0.113.9')->and(Acknowledgement::query()->count())->toBe(1);
});

it('does not let a person acknowledge what was not asked of them', function (): void {
    Queue::fake();
    $ana = staffer($this->center);
    $outsider = staffer($this->other);
    [$document] = publishDocument(DocumentKind::Policy, $this->center);
    $portal = teleworkPortalOf($outsider->id);

    expect(fn () => resolve(Acknowledge::class)->handle($portal, $document->id, null))->toThrow(ModelNotFoundException::class)
        ->and(Acknowledgement::query()->whereNotNull('acknowledged_at')->count())->toBe(0)
        ->and($ana->id)->not->toBe($outsider->id);
});

it('logs telework.acknowledged with ids and channel, never the address', function (): void {
    Queue::fake();
    $ana = staffer($this->center);
    [$document] = publishDocument(DocumentKind::Policy, $this->center);
    $portal = teleworkPortalOf($ana->id);
    Log::spy();

    resolve(Acknowledge::class)->handle($portal, $document->id, '203.0.113.9');

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []): bool => $message === 'telework.acknowledged'
        && $context === ['document_id' => $document->id, 'employee_id' => $ana->id, 'channel' => 'portal'])->once();
});

it('lists what is pending in the portal, newest versions only, and shows it gone once confirmed', function (): void {
    Queue::fake();
    $ana = staffer($this->center);
    publishDocument(DocumentKind::Policy, $this->center);
    [$latest] = publishDocument(DocumentKind::Policy, $this->center);
    [$risk] = publishDocument(DocumentKind::RiskInformation, $this->center);
    $slug = asPerson($ana->id);

    // Not a teleworker: the start offers the section while a document waits for them.
    $this->get(route('worker.pending', $slug))->assertInertia(fn (Assert $page) => $page
        ->where('frame.sections.0.key', 'telework')
        ->where('frame.sections.0.href', route('portal.telework.show', $slug))
        ->where('frame.sections.0.description', 'Documentos por confirmar')
        ->where('frame.sections.0.pending', 1)
        ->etc());
    $this->get(route('portal.telework.show', $slug))->assertInertia(fn (Assert $page) => $page
        ->has('pending.documents', 1)
        ->where('pending.documents.0.id', $latest->id)
        ->where('pending.documents.0.title', 'Política de Teletrabajo · versión 2')
        ->where('pending.documents.0.publishedOn', now()->setTimezone(config()->string('app.display_timezone'))->toDateString()));

    $this->post(route('portal.documents.acknowledge', [$slug, $latest->id]))->assertRedirect(route('portal.telework.show', $slug));

    $this->get(route('portal.telework.show', $slug))->assertInertia(fn (Assert $page) => $page->has('pending.documents', 0));
    $this->get(route('worker.pending', $slug))->assertInertia(fn (Assert $page) => $page->where('frame.sections', fn ($sections): bool => ! collect($sections)->contains('key', 'telework'))->etc());
    expect($risk->id)->not->toBe($latest->id);
});

it('keeps the documents of another person out of a portal', function (): void {
    Queue::fake();
    staffer($this->center);
    $outsider = staffer($this->other);
    publishDocument(DocumentKind::Policy, $this->center);

    $this->get(route('portal.telework.show', asPerson($outsider->id)))->assertInertia(fn (Assert $page) => $page->has('pending.documents', 0));
});

it('serves the PDF through the portal only to the person it was asked of', function (): void {
    Queue::fake();
    $ana = staffer($this->center);
    $outsider = staffer($this->other);
    [$document] = publishDocument(DocumentKind::Policy, $this->center);
    $slug = asPerson($ana->id);

    $response = $this->get(route('portal.documents.file', [$slug, $document->id]))->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->streamedContent())->toStartWith('%PDF');
    $this->get(route('portal.documents.file', [$slug, 'not-a-uuid']))->assertNotFound();
    $this->get(route('portal.documents.file', [asPerson($outsider->id), $document->id]))->assertNotFound();
    resolve(App\Modules\WorkerAccess\Support\WorkerSessionStore::class)->end();
    $this->get(route('portal.documents.file', [$slug, $document->id]))->assertRedirect(route('worker.home', $slug));
});

it('sends a visitor who tries to acknowledge to enter, and shows a validation error on a second try', function (): void {
    Queue::fake();
    $ana = staffer($this->center);
    [$document] = publishDocument(DocumentKind::Policy, $this->center);

    $this->post(route('portal.documents.acknowledge', [$this->tenant->slug, $document->id]))->assertRedirect(route('worker.home', $this->tenant->slug));
    $slug = asPerson($ana->id);
    $this->post(route('portal.documents.acknowledge', [$slug, $document->id]))->assertSessionHasNoErrors();
    $this->post(route('portal.documents.acknowledge', [$slug, $document->id]))->assertSessionHasErrors('document');
});

it('publishes without making the requests inline: a queued listener does it after the commit', function (): void {
    Queue::fake();
    staffer($this->center);

    [$document] = publishDocument(DocumentKind::Policy, $this->center);
    Acknowledgement::query()->delete();
    Queue::assertPushed(Illuminate\Events\CallQueuedListener::class, fn (Illuminate\Events\CallQueuedListener $job): bool => $job->class === RequestOnPublication::class);
    expect(is_subclass_of(RequestOnPublication::class, ShouldQueueAfterCommit::class))->toBeTrue()
        ->and(Acknowledgement::query()->count())->toBe(0);

    resolve(RequestOnPublication::class)->handle(new App\Modules\Telework\Events\DocumentPublished($this->tenant->id, [$document->id]));
    expect(Acknowledgement::query()->where('document_id', $document->id)->count())->toBe(1);
});

it('asks a big center with the same queries as a small one, counting only by chunks', function (): void {
    Queue::fake();
    $area = Database\Factories\Organization\AreaFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $count = function (int $people, WorkCenter $center) use ($area): int {
        EmployeeFactory::new()->count($people)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id, 'area_id' => $area->id]);
        $document = TeleworkDocument::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id, 'kind' => DocumentKind::Policy]);
        Illuminate\Support\Facades\DB::enableQueryLog();
        resolve(RequestAcknowledgements::class)->handle([$document->id]);
        $queries = count(Illuminate\Support\Facades\DB::getQueryLog());
        Illuminate\Support\Facades\DB::flushQueryLog();
        Illuminate\Support\Facades\DB::disableQueryLog();

        return $queries;
    };

    $small = $count(20, $this->other);
    $big = $count(400, $this->center);

    expect($big)->toBe($small)
        ->and(Acknowledgement::query()->count())->toBe(420);
});

it('waits two minutes and keeps one waiting email per person, listing everything pending', function (): void {
    Notification::fake();
    Queue::fake();
    $ana = staffer($this->center, ['name' => 'Ana Ruiz']);
    publishDocument(DocumentKind::Policy, $this->center);
    publishDocument(DocumentKind::Policy, $this->center);

    Queue::assertPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->delay === 120);
    $job = new SendPortalReminder($this->tenant->id, $ana->id, null);
    expect($job)->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing::class)
        ->and($job->uniqueFor)->toBe(600)
        ->and($job->uniqueId())->toBe("{$this->tenant->id}:{$ana->id}")
        ->and((new SendPortalReminder($this->tenant->id, null, 7))->uniqueId())->toBe("{$this->tenant->id}:user-7");

    app()->call($job->handle(...));

    Notification::assertSentOnDemand(PortalReminder::class, function (PortalReminder $notification, array $channels, AnonymousNotifiable $notifiable): bool {
        $lines = collect($notification->toMail($notifiable)->introLines);

        // The first version was superseded: only the one in force is listed.
        return $lines->contains('- Política de Teletrabajo · versión 2') && ! $lines->contains('- Política de Teletrabajo · versión 1');
    });
});

it('writes the Comisión email in the panel voice and the person email in the portal voice', function (): void {
    $member = (new DocumentsToConfirm('https://x.test/docs', 'Cora', new App\Modules\Tenancy\Data\CompanySummary('t', 'Acme', 'acme', false), ['Información sobre riesgos del Teletrabajo · versión 1']))->toMail(new AnonymousNotifiable);
    $person = (new PortalReminder('https://x.test/me/acme/telework', 'Ana', new App\Modules\Tenancy\Data\CompanySummary('t', 'Acme', 'acme', false), new PortalPendingData([], [], documents: [new PendingDocument('d', 'Política de Teletrabajo · versión 1', '2026-03-01')])))->toMail(new AnonymousNotifiable);

    expect($member->subject)->toBe('Tienes documentos por confirmar')
        ->and(implode(' ', $member->introLines))->toContain('debes leer y confirmar en el panel')
        ->and($member->outroLines)->toBe([])
        ->and($person->subject)->toBe('Tiene algo por confirmar')
        ->and(implode(' ', $person->outroLines))->toContain('no lo comparta');
});

it('lists everything pending in the portal in one email', function (): void {
    Notification::fake();
    $workplace = WorkplaceFactory::new()->for(TeleworkerFactory::new()->active()->create(['tenant_id' => $this->tenant->id, 'employee_id' => ($ana = staffer($this->center))->id, 'work_center_id' => $this->center->id]), 'teleworker')->create(['tenant_id' => $this->tenant->id]);
    ChecklistApplicationFactory::new()->create(['tenant_id' => $this->tenant->id, 'workplace_id' => $workplace->id, 'section' => Section::Two]);
    EquipmentItemFactory::new()->create(['tenant_id' => $this->tenant->id, 'teleworker_id' => $workplace->teleworker_id, 'description' => 'Silla ergonómica']);
    EvidenceRequestFactory::new()->create(['tenant_id' => $this->tenant->id, 'workplace_id' => $workplace->id]);
    VisitAuthorizationFactory::new()->create(['tenant_id' => $this->tenant->id, 'workplace_id' => $workplace->id]);
    publishDocument(DocumentKind::Policy, $this->center);

    app()->call((new SendPortalReminder($this->tenant->id, $ana->id, null))->handle(...));

    Notification::assertSentOnDemand(PortalReminder::class, function (PortalReminder $notification, array $channels, AnonymousNotifiable $notifiable): bool {
        $lines = array_map(strval(...), $notification->toMail($notifiable)->introLines);

        return collect(['Listas por contestar:', 'Documentos por confirmar:', 'Equipo por confirmar:', 'Fotos que pidió la Comisión:', 'Autorizaciones de visita:'])->every(fn (string $heading): bool => in_array($heading, $lines, true))
            && in_array('- Silla ergonómica', $lines, true)
            && array_any($lines, fn (string $line): bool => str_starts_with($line, '- Calle Hidalgo 45') && str_ends_with($line, 'Sección II'));
    });
});

it('counts each person asked once across documents, the staff and the Comisión, and asks nothing twice', function (): void {
    Queue::fake();
    $this->travelTo('2026-03-01 12:00:00');
    $ana = staffer($this->center);
    TeleworkerFactory::new()->active()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id]);
    $cora = memberOf($this->tenant, TenantRole::Committee);
    foreach ([$this->center, $this->other] as $center) {
        CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id, 'user_id' => $cora->id]);
    }
    $documents = [
        TeleworkDocument::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'kind' => DocumentKind::Policy]),
        TeleworkDocument::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'kind' => DocumentKind::RiskInformation]),
        TeleworkDocument::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->other->id, 'kind' => DocumentKind::RiskInformation]),
    ];
    $ids = array_map(fn (TeleworkDocument $document): string => $document->id, $documents);
    Log::spy();

    // Ana for the policy and the risk information of her center, Cora for the risk information of both: two people.
    expect(resolve(RequestAcknowledgements::class)->handle($ids))->toBe(2)
        ->and(Acknowledgement::query()->count())->toBe(4)
        ->and(Acknowledgement::query()->get()->every(fn (Acknowledgement $request): bool => $request->created_at?->equalTo(now()) === true && $request->updated_at?->equalTo(now()) === true))->toBeTrue();
    Queue::assertPushed(SendPortalReminder::class, 2);

    expect(resolve(RequestAcknowledgements::class)->handle($ids))->toBe(0);
    Log::shouldHaveReceived('info')->with('telework.acknowledgement_requested', Mockery::any())->once();
});

it('asks nothing of a Comisión member seated where there is no risk information', function (): void {
    $cora = memberOf($this->tenant, TenantRole::Committee);

    expect(resolve(RequestAcknowledgements::class)->forUser($cora->id, $this->center->id))->toBe(0)
        ->and(Acknowledgement::query()->count())->toBe(0);
});

it('adds up the Comisión members asked across documents', function (): void {
    Queue::fake();
    foreach ([$this->center, $this->other] as $center) {
        CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id, 'user_id' => memberOf($this->tenant, TenantRole::Committee)->id]);
    }
    $ids = array_map(fn (WorkCenter $center): string => TeleworkDocument::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id, 'kind' => DocumentKind::RiskInformation])->id, [$this->center, $this->other]);

    expect(resolve(RequestAcknowledgements::class)->handle($ids))->toBe(2);
});

it('keeps «Tiene pendientes en su portal» when the portal asks for more than confirming', function (): void {
    $company = new App\Modules\Tenancy\Data\CompanySummary('t', 'Acme', 'acme', false);
    $pending = new PortalPendingData([new App\Modules\Telework\Data\PendingChecklist('w', 'Casa', 1, 'Sección I')], [], documents: [new PendingDocument('d', 'Política de Teletrabajo · versión 1', '2026-03-01')]);
    $mail = (new PortalReminder('https://x.test/me/acme/telework', 'Ana', $company, $pending))->toMail(new AnonymousNotifiable);

    expect($mail->subject)->toBe('Tiene pendientes en su portal')
        ->and($mail->actionText)->toBe('Abrir mi portal');
});

it('keeps every request when the mail quota runs out: nothing is mailed, nothing is undone', function (): void {
    Queue::fake();
    Log::spy();
    staffer($this->center);
    staffer($this->center);
    $path = tempnam(sys_get_temp_dir(), 'doc');
    file_put_contents($path, "%PDF-1.4\n%%EOF\n");
    withMailQuota($this->tenant, 1);

    expect(fn () => resolve(PublishDocument::class)->handle(DocumentKind::Policy, $path, [$this->center->id], [], $this->hr->id))->not->toThrow(Throwable::class);
    $document = TeleworkDocument::query()->sole();

    expect(resolve(RequestAcknowledgements::class)->handle([$document->id]))->toBe(2);

    expect(Acknowledgement::query()->where('document_id', $document->id)->count())->toBe(2);
    Queue::assertNotPushed(SendPortalReminder::class);
    Log::shouldHaveReceived('info')->with('telework.acknowledgement_requested', ['document_ids' => [$document->id], 'employees' => 2, 'users' => 0])->once();
    Log::shouldHaveReceived('info')->with('telework.acknowledgement_mail_withheld', ['document_ids' => [$document->id], 'employees' => 2, 'users' => 0])->once();
});

it('holds the mail only for who can be mailed: employees with an address and the Comisión', function (): void {
    Queue::fake();
    $ana = staffer($this->center, ['email' => 'ana@acme.test']);
    $paper = staffer($this->center, ['email' => null]);
    TeleworkerFactory::new()->active()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id]);
    TeleworkerFactory::new()->active()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $paper->id]);
    $member = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'user_id' => $member->id]);
    [$risk] = publishDocument(DocumentKind::RiskInformation, $this->center);
    Acknowledgement::query()->delete();
    Queue::fake();
    withMailQuota($this->tenant, 2);

    expect(resolve(RequestAcknowledgements::class)->handle([$risk->id]))->toBe(3);

    expect(Acknowledgement::query()->count())->toBe(3);
    Queue::assertPushed(SendPortalReminder::class, 2);
    Queue::assertNotPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->employeeId === $paper->id);
    Queue::assertPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->employeeId === $ana->id);
    Queue::assertPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->userId === $member->id);
});

it('keeps the request of someone who joins the roster when the quota is gone: joining is never undone by the mail', function (): void {
    Queue::fake();
    $person = staffer($this->center);
    publishDocument(DocumentKind::Policy, $this->center);
    Acknowledgement::query()->delete();
    Queue::fake();
    withMailQuota($this->tenant, 1);
    resolve(App\Modules\Billing\Contracts\MailQuota::class)->reserve(1);

    resolve(RequestPolicyFromNewStaff::class)->handle(new EmployeeCreated($this->tenant->id, $person->id, $this->center->id));

    expect(Acknowledgement::query()->where('employee_id', $person->id)->count())->toBe(1);
    Queue::assertNotPushed(SendPortalReminder::class);
});

it('asks nobody while the company has no NOM-037: the module is off, so no request and no mail are made', function (string $event): void {
    Queue::fake();
    [$policy] = publishDocument(DocumentKind::Policy, $this->center);
    Acknowledgement::query()->delete();
    $person = staffer($this->center);
    resolve(App\Modules\Tenancy\Contracts\CompanyModules::class)->syncPlan($this->tenant->id, ['seating'], Carbon\CarbonImmutable::now(config('app.display_timezone')));

    match ($event) {
        'publication' => resolve(RequestOnPublication::class)->handle(new App\Modules\Telework\Events\DocumentPublished($this->tenant->id, [$policy->id])),
        'created' => resolve(RequestPolicyFromNewStaff::class)->handle(new EmployeeCreated($this->tenant->id, $person->id, $this->center->id)),
        'reactivated' => resolve(RequestPolicyFromNewStaff::class)->handle(new EmployeeReactivated($this->tenant->id, $person->id, $this->center->id)),
        'moved' => resolve(RequestPolicyFromNewStaff::class)->handle(new EmployeeMoved($this->tenant->id, $person->id, $this->other->id, $this->center->id)),
    };

    expect(Acknowledgement::query()->count())->toBe(0);
    Queue::assertNotPushed(SendPortalReminder::class);
})->with(['publication', 'created', 'reactivated', 'moved']);

it('asks again when the company gets NOM-037 back: the guard only holds while the module is off', function (): void {
    Queue::fake();
    [$policy] = publishDocument(DocumentKind::Policy, $this->center);
    Acknowledgement::query()->delete();
    $person = staffer($this->center);
    $modules = resolve(App\Modules\Tenancy\Contracts\CompanyModules::class);
    $modules->syncPlan($this->tenant->id, ['seating'], Carbon\CarbonImmutable::now(config('app.display_timezone')));
    resolve(RequestOnPublication::class)->handle(new App\Modules\Telework\Events\DocumentPublished($this->tenant->id, [$policy->id]));
    $modules->syncPlan($this->tenant->id, ['nom037'], Carbon\CarbonImmutable::now(config('app.display_timezone')));

    resolve(RequestOnPublication::class)->handle(new App\Modules\Telework\Events\DocumentPublished($this->tenant->id, [$policy->id]));

    expect(Acknowledgement::query()->where('employee_id', $person->id)->count())->toBe(1);
});

it('keeps the document of the center a person left out of their portal, their start and their email', function (): void {
    Queue::fake();
    $ana = staffer($this->center, ['email' => 'ana@acme.test']);
    [$old] = publishDocument(DocumentKind::Policy, $this->center);
    [$new] = publishDocument(DocumentKind::Policy, $this->other);
    $ana->update(['work_center_id' => $this->other->id]);
    $portal = teleworkPortalOf($ana->id);
    $titles = fn (): array => array_map(fn (PendingDocument $document): string => $document->id, resolve(App\Modules\Telework\Support\PortalPending::class)->for($portal)->documents);

    // Asked of her when she arrives at the new center, as the listener does.
    Acknowledgement::query()->where('employee_id', $ana->id)->where('document_id', $new->id)->delete();
    expect($titles())->toBe([]);

    resolve(RequestAcknowledgements::class)->forEmployee($ana->id, $this->other->id, DocumentKind::Policy);
    expect($titles())->toBe([$new->id])
        ->and(Acknowledgement::query()->where('employee_id', $ana->id)->where('document_id', $old->id)->whereNull('acknowledged_at')->count())->toBe(1);

    $link = resolve(TeleworkWorkerSection::class)->for(new App\Modules\WorkerAccess\Data\WorkerIdentity($this->tenant->id, $ana->id, 'Acme', 'Ana'));
    expect($link?->pending)->toBe(1);
});

it('shows no «Su teletrabajo» in the start of a company without NOM-037, though a document still waits', function (): void {
    Queue::fake();
    $ana = staffer($this->center, ['email' => 'ana@acme.test']);
    publishDocument(DocumentKind::Policy, $this->center);
    $section = fn (): ?App\Modules\WorkerAccess\Data\WorkerSectionLink => resolve(TeleworkWorkerSection::class)->for(new App\Modules\WorkerAccess\Data\WorkerIdentity($this->tenant->id, $ana->id, 'Acme', 'Ana'));
    expect($section()?->pending)->toBe(1);

    resolve(App\Modules\Tenancy\Contracts\CompanyModules::class)->syncPlan($this->tenant->id, ['seating'], Carbon\CarbonImmutable::now(config('app.display_timezone')));

    expect($section())->toBeNull();
});

it('does not let a person acknowledge the version of the center they left, though it was asked of them', function (): void {
    Queue::fake();
    $ana = staffer($this->center);
    [$old] = publishDocument(DocumentKind::Policy, $this->center);
    $ana->update(['work_center_id' => $this->other->id]);

    expect(fn () => resolve(Acknowledge::class)->handle(teleworkPortalOf($ana->id), $old->id, null))->toThrow(ValidationException::class);

    expect(Acknowledgement::query()->where('document_id', $old->id)->sole()->acknowledged_at)->toBeNull();
});

it('still lets the Comisión confirm in the panel the version asked of them, whatever center they work in', function (): void {
    Queue::fake();
    $member = memberOf($this->tenant, TenantRole::Hr);
    [$risk] = publishDocument(DocumentKind::RiskInformation, $this->center);
    Acknowledgement::factory()->create(['tenant_id' => $this->tenant->id, 'document_id' => $risk->id, 'employee_id' => null, 'user_id' => $member->id]);

    resolve(Acknowledge::class)->inPanel($member->id, $risk->id, null);

    expect(Acknowledgement::query()->where('user_id', $member->id)->sole()->acknowledged_at)->not->toBeNull();
});

it('keeps the document of the center they left out of the reminder email', function (): void {
    $ana = staffer($this->center, ['email' => 'ana@acme.test']);
    publishDocument(DocumentKind::Policy, $this->center);
    $ana->update(['work_center_id' => $this->other->id]);
    // The queue here is synchronous: only what the job does from now on is watched.
    Notification::fake();

    SendPortalReminder::dispatchSync($this->tenant->id, $ana->id, null);

    Notification::assertNothingSent();
});

it('retries a failed request by itself: three tries, waiting a minute and then five, whatever Horizon says', function (string $event, string $listener): void {
    [$policy] = publishDocument(DocumentKind::Policy, $this->center);
    $person = staffer($this->center);
    Queue::fake();

    Event::dispatch(match ($event) {
        'publication' => new App\Modules\Telework\Events\DocumentPublished($this->tenant->id, [$policy->id]),
        'created' => new EmployeeCreated($this->tenant->id, $person->id, $this->center->id),
        'reactivated' => new EmployeeReactivated($this->tenant->id, $person->id, $this->center->id),
        'moved' => new EmployeeMoved($this->tenant->id, $person->id, $this->other->id, $this->center->id),
    });

    $jobs = Queue::pushed(Illuminate\Events\CallQueuedListener::class, fn (Illuminate\Events\CallQueuedListener $job): bool => $job->class === $listener);
    expect($jobs)->toHaveCount(1)
        ->and($jobs->first()->tries)->toBe(3)
        ->and($jobs->first()->backoff)->toBe([60, 300]);
})->with([
    'publication' => ['publication', RequestOnPublication::class],
    'created' => ['created', RequestPolicyFromNewStaff::class],
    'reactivated' => ['reactivated', RequestPolicyFromNewStaff::class],
    'moved' => ['moved', RequestPolicyFromNewStaff::class],
]);

/** A listener running as the worker's second try would: the first one failed. */
function asTeleworkRetry(object $listener): object
{
    $job = Mockery::mock(Illuminate\Contracts\Queue\Job::class);
    $job->shouldReceive('attempts')->andReturn(2);
    $listener->setJob($job);

    return $listener;
}

it('mails on the retry the ones whose request a failed first try left unmailed, and nobody who confirmed or has no address', function (): void {
    $waiting = staffer($this->center, ['email' => 'espera@acme.test']);
    $confirmed = staffer($this->center);
    $paper = staffer($this->center, ['email' => null]);
    [$policy] = publishDocument(DocumentKind::Policy, $this->center);
    Acknowledgement::query()->where('employee_id', $confirmed->id)->update(['acknowledged_at' => now(), 'channel' => AckChannel::Portal]);
    Queue::fake();
    $event = new App\Modules\Telework\Events\DocumentPublished($this->tenant->id, [$policy->id]);

    // Everything is already kept, as a try that died before queueing the mail leaves it: asking again, without a retry, mails nobody.
    resolve(RequestOnPublication::class)->handle($event);
    Queue::assertNotPushed(SendPortalReminder::class);

    asTeleworkRetry(resolve(RequestOnPublication::class))->handle($event);

    Queue::assertPushed(SendPortalReminder::class, 1);
    Queue::assertPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->employeeId === $waiting->id);
    expect(Acknowledgement::query()->count())->toBe(3)->and($paper->email)->toBeNull();
});

it('mails on the retry the Comisión member whose request was kept but not mailed', function (): void {
    $member = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'user_id' => $member->id]);
    [$risk] = publishDocument(DocumentKind::RiskInformation, $this->center);
    Queue::fake();
    $event = new App\Modules\Telework\Events\DocumentPublished($this->tenant->id, [$risk->id]);

    asTeleworkRetry(resolve(RequestOnPublication::class))->handle($event);

    Queue::assertPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->userId === $member->id && $job->employeeId === null);
});

it('mails on the retry the newcomer whose request was kept but not mailed, and holds the quota for that one mail', function (): void {
    $person = staffer($this->center);
    publishDocument(DocumentKind::Policy, $this->center);
    Queue::fake();
    // The first request was mailed when the policy was published (the queue here is synchronous): one of the two is spent.
    withMailQuota($this->tenant, 2);
    $event = new EmployeeCreated($this->tenant->id, $person->id, $this->center->id);

    resolve(RequestPolicyFromNewStaff::class)->handle($event);
    Queue::assertNothingPushed();

    asTeleworkRetry(resolve(RequestPolicyFromNewStaff::class))->handle($event);

    Queue::assertPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->employeeId === $person->id);
    expect(App\Modules\Billing\Models\UsageCounter::query()->where('meter', 'email_campaign')->sole()->reserved)->toBe(1);
});

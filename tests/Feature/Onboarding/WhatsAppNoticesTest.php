<?php

declare(strict_types=1);

use App\Modules\Onboarding\Actions\OpenOnboardingFile;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Jobs\SendContractAcknowledgementRequest;
use App\Modules\Onboarding\Jobs\SendDocumentRejected;
use App\Modules\Onboarding\Jobs\SendOnboardingDocuments;
use App\Modules\Onboarding\Notifications\ContractAcknowledgementRequested;
use App\Modules\Onboarding\Notifications\DocumentRejected;
use App\Modules\Onboarding\Notifications\OnboardingDocumentsRequested;
use App\Modules\Organization\Models\Employee;
use App\Modules\WorkerAccess\Models\SentNotice;
use Database\Factories\Onboarding\DocumentRequirementFactory;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendOnboardingDocuments::class, SendDocumentRejected::class, SendContractAcknowledgementRequest::class, OpenOnboardingFile::class);

/*
 * The notices of Ingreso (criterio C-17) reach the new person by mail, as always, and also by WhatsApp when the company reaches
 * them there (decision 1): the documents to hand in once their file opens (5 minutes later, after the invitation to the portal),
 * a document sent back, and the contract to acknowledge. The WhatsApp only names the company; its button opens «Mi ingreso».
 */

beforeEach(function (): void {
    $this->travelTo('2026-11-30 18:00:00');
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Aceros del Norte', 'slug' => 'acme']));
    $this->person = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Gerardo Treviño', 'email' => 'gerardo@acme.test', 'mobile' => '+528186875767']);
    $this->file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'employee_id' => $this->person->id, 'status' => FileStatus::Collecting]);
    $this->owed = OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'onboarding_file_id' => $this->file->id, 'name' => 'CURP', 'position' => 0]);
    Notification::fake();
    Queue::fake();
});

function onboardingNotice(): SentNotice
{
    return SentNotice::query()->sole();
}

it('queues the documents notice 5 minutes after a file opens, so the invitation to the portal goes first', function (): void {
    $newcomer = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    DocumentRequirementFactory::new()->createOne(['tenant_id' => $this->tenant->id]);

    $file = resolve(OpenOnboardingFile::class)->handle($newcomer->id);
    resolve(OpenOnboardingFile::class)->handle($newcomer->id);

    Queue::assertPushed(SendOnboardingDocuments::class, 1);
    Queue::assertPushed(SendOnboardingDocuments::class, fn (SendOnboardingDocuments $job): bool => $job->tenantId === $this->tenant->id && $job->fileId === $file?->id
        && $job->delay instanceof DateTimeInterface && $job->delay->getTimestamp() === now()->addMinutes(5)->getTimestamp());
});

it('asks the person for their documents by mail and WhatsApp, and opens «Mi ingreso»', function (): void {
    app()->call([new SendOnboardingDocuments($this->tenant->id, $this->file->id), 'handle']);

    expect(whatsAppNotices())->toBe([['onboarding_documents_v1', $this->person->id, ['Aceros del Norte']]])
        ->and(onboardingNotice()->route_name)->toBe('portal.onboarding.show')
        ->and(onboardingNotice()->subject_id)->toBe($this->file->id);
    Notification::assertSentOnDemand(OnboardingDocumentsRequested::class, function (OnboardingDocumentsRequested $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);
        $html = (string) $message->render();

        return $notifiable->routes['mail'] === 'gerardo@acme.test'
            && $message->subject === 'Suba sus documentos de ingreso'
            && str_contains($html, 'Hola, Gerardo Treviño')
            && str_contains($html, 'Aceros del Norte le pide')
            && str_contains($html, route('portal.onboarding.show', 'acme'));
    });
});

it('asks nothing of a file that is no longer open, or has nothing left to hand in', function (Closure $state): void {
    $state($this);

    app()->call([new SendOnboardingDocuments($this->tenant->id, $this->file->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
})->with([
    'complete' => [fn (object $test) => $test->file->update(['status' => FileStatus::Complete, 'completed_at' => now()])],
    'cancelled' => [fn (object $test) => $test->file->update(['status' => FileStatus::Cancelled])],
    'every document handed in' => [fn (object $test) => $test->owed->update(OnboardingDocumentFactory::new()->uploaded()->raw(['tenant_id' => $test->tenant->id, 'onboarding_file_id' => $test->file->id]))],
    'gone' => [fn (object $test) => $test->file->delete()],
]);

it('still asks for a document that was sent back', function (): void {
    $this->owed->update(OnboardingDocumentFactory::new()->rejected()->raw(['tenant_id' => $this->tenant->id, 'onboarding_file_id' => $this->file->id]));

    app()->call([new SendOnboardingDocuments($this->tenant->id, $this->file->id), 'handle']);

    expect(whatsAppNotices())->toHaveCount(1);
    Notification::assertSentOnDemandTimes(OnboardingDocumentsRequested::class, 1);
});

it('reaches by WhatsApp alone whoever has no email', function (): void {
    $this->person->update(['email' => null]);

    app()->call([new SendOnboardingDocuments($this->tenant->id, $this->file->id), 'handle']);

    expect(whatsAppNotices())->toBe([['onboarding_documents_v1', $this->person->id, ['Aceros del Norte']]]);
    Notification::assertSentOnDemandTimes(OnboardingDocumentsRequested::class, 0);
});

it('mails alone whoever came on an incomplete roster, out of the Roster until their onboarding completes them', function (): void {
    $this->person->update(['gender' => null]);

    app()->call([new SendOnboardingDocuments($this->tenant->id, $this->file->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(OnboardingDocumentsRequested::class, 1);
});

it('tells a document was sent back by mail and WhatsApp, without naming it', function (): void {
    $rejected = OnboardingDocumentFactory::new()->rejected()->createOne(['tenant_id' => $this->tenant->id, 'onboarding_file_id' => $this->file->id, 'name' => 'INE', 'position' => 1]);

    app()->call([new SendDocumentRejected($this->tenant->id, $rejected->id), 'handle']);

    expect(whatsAppNotices())->toBe([['onboarding_document_rejected_v1', $this->person->id, ['Aceros del Norte']]])
        ->and(onboardingNotice()->route_name)->toBe('portal.onboarding.show')
        ->and(onboardingNotice()->subject_id)->toBe($rejected->id);
    Notification::assertSentOnDemandTimes(DocumentRejected::class, 1);
});

it('asks for the contract acknowledgement by mail and WhatsApp', function (): void {
    app()->call([new SendContractAcknowledgementRequest($this->tenant->id, $this->file->id), 'handle']);

    expect(whatsAppNotices())->toBe([['contract_to_acknowledge_v1', $this->person->id, ['Aceros del Norte']]])
        ->and(onboardingNotice()->route_name)->toBe('portal.onboarding.show')
        ->and(onboardingNotice()->subject_id)->toBe($this->file->id);
    Notification::assertSentOnDemandTimes(ContractAcknowledgementRequested::class, 1);
});

it('tells nothing, by mail or WhatsApp, to someone who no longer works here', function (Closure $send): void {
    $this->person->update(['deactivated_at' => now(), 'terminated_on' => now()->toDateString()]);

    app()->call([$send($this), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
})->with([
    'documents' => [fn (object $test) => new SendOnboardingDocuments($test->tenant->id, $test->file->id)],
    'document rejected' => [fn (object $test) => new SendDocumentRejected($test->tenant->id, OnboardingDocumentFactory::new()->rejected()->createOne(['tenant_id' => $test->tenant->id, 'onboarding_file_id' => $test->file->id, 'position' => 1])->id)],
    'contract' => [fn (object $test) => new SendContractAcknowledgementRequest($test->tenant->id, $test->file->id)],
]);

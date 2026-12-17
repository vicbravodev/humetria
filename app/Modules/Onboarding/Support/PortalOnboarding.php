<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\MaritalStatus;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use App\Modules\WorkerAccess\Data\WorkerIdentity;

/**
 * «Mi ingreso» of the person of the session: their file while it is not complete, and what its page shows them. Only their
 * own data: their documents (never what they hold), their CURP, RFC and NSS, and the data of their contract.
 */
final readonly class PortalOnboarding
{
    public function __construct(private Newcomers $people, private WorkCenters $centers, private IdentityDocuments $identity, private ContractSheet $sheet, private WorkerCredentials $keys, private FirstDay $firstDay, private DocumentCurp $curp) {}

    /** The person's file in progress; null once it is complete or cancelled, or when they have none. */
    public static function openFile(string $employeeId): ?OnboardingFile
    {
        return OnboardingFile::inProgress()->where('employee_id', $employeeId)->latest()->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function page(WorkerIdentity $person, OnboardingFile $file, string $slug): array
    {
        [$shared, $draft, $contract, $acknowledged] = $this->shared($person->employeeId, $file);

        return [
            'slug' => $slug,
            'company' => $person->companyName,
            ...$shared,
            // Their contract as RH prints it, to read and sign its acknowledgement once it has its ten fractions; signed, its acta.
            'contractSheet' => [
                'printable' => $draft->printable(),
                'kind' => $draft->kind,
                'contract' => $draft->text(),
                'worker' => $draft->worker,
                'sha256' => $draft->printable() ? $draft->sha256() : null,
                'acknowledged' => $acknowledged,
                'signUrl' => $draft->printable() && ! $acknowledged
                    ? route('signatures.portal.show', ['tenant' => $slug, 'kind' => ContractSignableSource::KIND, 'reference' => $file->id]) : null,
                'actaUrl' => $acknowledged && $contract?->acknowledged_signature_id !== null ? route('signatures.portal.print', [$slug, $contract->acknowledged_signature_id]) : null,
                // The acknowledgement takes a key: without one in use, where to create it.
                'hasKey' => $this->keys->hasPasskey($person->employeeId),
                'keyUrl' => route('worker.key.show', $slug),
            ],
        ];
    }

    /**
     * «Mi ingreso» as the app reads it (contract docs/api/jornada.md §5.1): what the page shows, and of the contract whether it
     * may be acknowledged and the document to sign it with (`sign`: the kind and reference the app signs, §5.3), not addresses.
     *
     * @return array<string, mixed>
     */
    public function forApp(string $employeeId, OnboardingFile $file): array
    {
        [$shared, $draft, , $acknowledged] = $this->shared($employeeId, $file);

        return [
            ...$shared,
            'contractSheet' => [
                'printable' => $draft->printable(),
                'kind' => $draft->kind,
                'acknowledged' => $acknowledged,
                'sign' => $draft->printable() && ! $acknowledged ? ['kind' => ContractSignableSource::KIND, 'reference' => $file->id] : null,
            ],
        ];
    }

    /**
     * What the portal's page and the app read alike, with the contract's draft, its row and whether its acknowledgement is signed.
     *
     * @return array{array<string, mixed>, ContractDraft, EmploymentContract|null, bool}
     */
    private function shared(string $employeeId, OnboardingFile $file): array
    {
        $documents = OnboardingDocument::query()->where('onboarding_file_id', $file->id)->orderBy('position')->orderBy('id')
            ->get(['id', 'name', 'required', 'status', 'rejection_reason', 'rejection_note']);
        $entry = $this->people->find($employeeId);
        $contract = EmploymentContract::query()->where('onboarding_file_id', $file->id)->first();
        $identity = $this->identity->for($employeeId);
        $draft = $this->sheet->for($file);

        return [[
            ...$this->firstDay->of($employeeId, $entry),
            'center' => $entry?->workCenterId === null ? null : $this->centers->findActive($entry->workCenterId)?->name,
            // The required ones, as RH counts them: an optional document never holds the file back.
            'progress' => ['ready' => $documents->where('required', true)->where('status', DocumentStatus::Accepted)->count(), 'total' => $documents->where('required', true)->count()],
            'documents' => $documents->map(fn (OnboardingDocument $document): array => [
                'id' => $document->id,
                'name' => $document->name,
                'required' => $document->required,
                'status' => $document->status->value,
                'rejection' => $document->rejection_reason === null ? null : ['reason' => $document->rejection_reason->label(), 'note' => $document->rejection_note],
            ])->values()->all(),
            'identity' => ['curp' => $identity?->curp, 'rfc' => $identity?->rfc, 'nss' => $identity?->nss],
            // The CURP of the PDF they handed in, to find it written while they have none: they check it and save it.
            'curpFromPdf' => $this->curp->forPerson($file->id, $identity?->curp),
            'contract' => [
                'maritalStatus' => $contract?->marital_status,
                'nationality' => $contract?->nationality,
                'address' => $contract?->address,
                'genderConfirmed' => $contract?->gender_confirmed,
                'beneficiaries' => $contract->beneficiaries ?? [],
            ],
            'maritalStatuses' => array_map(fn (MaritalStatus $status): array => ['value' => $status->value, 'label' => $status->label()], MaritalStatus::cases()),
        ], $draft, $contract, $contract?->acknowledgement()['state'] === 'signed'];
    }
}

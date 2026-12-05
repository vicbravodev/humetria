<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Onboarding\Actions\AcknowledgeContract;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Signatures\Contracts\ReadBehindProof;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Tenancy\Contracts\Companies;

/**
 * The acknowledgement of the contract of art. 25 LFT (criterio C-16 of reclutamiento) as a document the person signs (spec
 * «Firma por documento» §7): the reference is their open file, and the text is the contract as it reads when they sign, which
 * the acta freezes. Asked once it has its ten fractions and while no acknowledgement of it is in force, in a company with
 * Ingreso; signed with a stroke and the person's key only: never at the tablet (the salary on a shared screen) and never as a
 * confirmation without a signature. Only a change RH makes to the terms asks again. The valid signature of the contract is
 * still the one on paper.
 */
final readonly class ContractSignableSource implements ReadBehindProof, SignableSource
{
    public const string KIND = 'onboarding.contract';

    public function __construct(private ContractSheet $sheet, private Companies $companies, private FileProgress $progress, private AcknowledgeContract $acknowledge) {}

    public function kinds(): array
    {
        return [self::KIND];
    }

    public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
    {
        // An id of another shape is no file (and never reaches a uuid column); the acknowledgement takes no answer.
        if ($kind !== self::KIND || $answer !== [] || $signer->employeeId === null || preg_match(Signer::UUID, $reference) !== 1) {
            return null;
        }

        $file = PortalOnboarding::openFile($signer->employeeId);

        return $file?->id === $reference ? $this->document($file) : null;
    }

    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
    {
        if ($signer->employeeId === null || preg_match(Signer::UUID, $document->reference) !== 1) {
            return false;
        }

        $file = OnboardingFile::query()->whereKey($document->reference)->lockForUpdate()->first();
        // Under the lock, one draft: the contract must still be the person's open one, asked and reading as it was signed.
        $draft = $file === null || PortalOnboarding::openFile($signer->employeeId)?->id !== $file->id ? null : $this->asked($file);

        if ($file === null || $draft === null || self::text($draft) !== $document->text) {
            return false;
        }

        $this->acknowledge->handle($file, $draft, $signatureId);

        return true;
    }

    public function pendingFor(Signer $signer): array
    {
        $file = $signer->employeeId === null ? null : PortalOnboarding::openFile($signer->employeeId);
        $document = $file === null ? null : $this->document($file);

        return $document === null ? [] : [$document];
    }

    /**
     * The open files whose contract waits for its acknowledgement.
     * ponytail: writes the contract of every open file (a few queries each); a stored «whole» flag if they grow to hundreds.
     */
    public function pendingCount(): int
    {
        if ($this->companies->current()->stopped('onboarding')) {
            return 0;
        }

        // ponytail: drafts the contract of each open file (about six queries a file); the open files are the hires in progress,
        // dozens at most. Batch ContractSheet if a company ever keeps hundreds of onboardings open.
        return OnboardingFile::inProgress()->get()->filter(fn (OnboardingFile $file): bool => $this->asked($file) !== null)->count();
    }

    /** RH prints someone else's acta with the permission that opens the contract (it shows the salary, CURP and address). */
    public function ability(): string
    {
        return 'review-onboarding-documents';
    }

    /**
     * Someone else's acta of a contract, to whoever reviews the documents: the contract's page shows them every file, with no
     * restriction by center, so it is enough that the file is still one of the company's.
     */
    public function mayPrint(string $kind, string $reference, int $userId): bool
    {
        return $kind === self::KIND && preg_match(Signer::UUID, $reference) === 1 && OnboardingFile::query()->whereKey($reference)->exists();
    }

    /**
     * The contract as a document while it is asked. Signing it completes the file when it is all the file waits for: then
     * the person goes back to their start, as «Mi ingreso» closes.
     */
    private function document(OnboardingFile $file): ?SignableDocument
    {
        $draft = $this->asked($file);

        if ($draft === null) {
            return null;
        }

        $slug = $this->companies->current()->slug;
        $back = $this->progress->onlyAcknowledgementLeft($file) ? route('worker.home', $slug) : route('portal.onboarding.show', $slug);

        return new SignableDocument(self::KIND, $file->id, $draft->title, self::text($draft), null, true, false, null, $back);
    }

    /** The contract as it reads now, while its acknowledgement is asked: whole, none in force, in a company with Ingreso. */
    private function asked(OnboardingFile $file): ?ContractDraft
    {
        if ($this->companies->current()->stopped('onboarding')) {
            return null;
        }

        $draft = $this->sheet->for($file);
        $contract = EmploymentContract::query()->where('onboarding_file_id', $file->id)->first(['id', 'acknowledged_at', 'acknowledgement_outdated']);

        return $draft->printable() && $contract?->acknowledgement()['state'] !== 'signed' ? $draft : null;
    }

    /** The contract as the person reads it and RH prints it, word for word, and what signing it says. */
    private static function text(ContractDraft $draft): string
    {
        return implode("\n\n", [
            "{$draft->title}\n{$draft->employer}",
            $draft->intro,
            ...array_map(fn (array $clause): string => "{$clause['number']}. {$clause['title']}. {$clause['body']}", $draft->clauses()),
            $draft->closing,
            'Firmo que recibí y leí este contrato. Este acuse no sustituye mi firma del contrato en papel.',
        ]);
    }
}

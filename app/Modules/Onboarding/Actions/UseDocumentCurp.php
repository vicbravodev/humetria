<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Guardar como su CURP» or «Usar la del PDF»: whoever reviews the documents records the CURP read from the person's «CURP»
 * document as theirs, in place of the one on file if it differs. Organization keeps it encrypted and fills their gender.
 */
final readonly class UseDocumentCurp
{
    public function __construct(private IdentityDocuments $identity) {}

    /** @throws ValidationException on `curp` when the document has none read, or another person of the company has it. */
    public function handle(OnboardingDocument $document): void
    {
        $curp = $document->read_curp ?? throw ValidationException::withMessages(['curp' => 'Este documento no tiene una CURP leída: recarga la página.']);
        $employeeId = OnboardingFile::query()->whereKey($document->onboarding_file_id)->value('employee_id');

        if (! is_string($employeeId) || $this->identity->record($employeeId, new IdentityDocumentsData($curp, null, null))->status !== 'saved') {
            throw ValidationException::withMessages(['curp' => 'Esta CURP ya está registrada en tu empresa.']);
        }

        Log::info('onboarding.document_curp_used', ['document_id' => $document->id, 'file_id' => $document->onboarding_file_id]);
    }
}

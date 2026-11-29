<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Jobs\SendContractAcknowledgementRequest;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\ContractPage;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Pedir el acuse en su portal»: RH asks the person, by email, to read their contract and acknowledge it, while there is
 * something to acknowledge (the contract has its ten fractions, has no acknowledgement in force and the file is open, so
 * «Mi ingreso» shows it). Logs carry the file's id only.
 */
final readonly class RequestContractAcknowledgement
{
    public function __construct(private ContractPage $page) {}

    /** @throws ValidationException on `acknowledgement` when there is nothing to acknowledge. */
    public function handle(OnboardingFile $file): void
    {
        if (! $this->page->askable($file)) {
            throw ValidationException::withMessages(['acknowledgement' => 'No hay acuse que pedir: el contrato aún no está completo, ya tiene su acuse o el expediente está cerrado.']);
        }

        SendContractAcknowledgementRequest::dispatch($file->tenant_id, $file->id);
        Log::info('onboarding.acknowledgement_requested', ['file_id' => $file->id]);
    }
}

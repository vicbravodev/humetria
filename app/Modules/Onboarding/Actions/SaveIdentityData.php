<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Enums\MaritalStatus;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The person's data for their contract, from their portal: their CURP, RFC and NSS go to Organization (which fills their
 * gender from the CURP), whether the gender of their CURP is right, and the art. 25 fr. I data (marital status,
 * nationality and address), encrypted on the contract of their file and nowhere else. Nothing is kept when a document is
 * refused: the person sees why on its field.
 */
final readonly class SaveIdentityData
{
    private const array DUPLICATE = [
        'curp' => 'Esta CURP ya está registrada en tu empresa',
        'rfc' => 'Este RFC ya está registrado en tu empresa',
        'nss' => 'Este NSS ya está registrado en tu empresa',
    ];

    private const array INVALID = [
        'curp' => 'La CURP no tiene un formato válido',
        'rfc' => 'El RFC no tiene un formato válido',
        'nss' => 'El NSS no tiene un formato válido',
    ];

    public function __construct(private IdentityDocuments $documents) {}

    /** @throws ValidationException on the document Organization refused. */
    public function handle(OnboardingFile $file, IdentityDocumentsData $documents, ?bool $genderConfirmed, ?MaritalStatus $maritalStatus, ?string $nationality, ?string $address): void
    {
        $outcome = $this->documents->record($file->employee_id, $documents);

        if ($outcome->status !== 'saved') {
            $field = $outcome->field ?? 'curp';

            throw ValidationException::withMessages([$field => ($outcome->status === 'duplicate' ? self::DUPLICATE : self::INVALID)[$field] ?? self::INVALID['curp']]);
        }

        $contract = EmploymentContract::query()->createOrFirst(['onboarding_file_id' => $file->id], ['tenant_id' => $file->tenant_id]);
        $contract->update([
            'marital_status' => $maritalStatus?->value, 'nationality' => $nationality, 'address' => $address,
            'gender_confirmed' => $genderConfirmed ?? $contract->gender_confirmed,
        ]);

        Log::info('onboarding.identity_saved', ['file_id' => $file->id, 'gender_confirmed' => $contract->gender_confirmed]);
    }
}

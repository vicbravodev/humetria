<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Enums\MaritalStatus;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use Illuminate\Support\Facades\DB;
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
        'curp' => 'Esta CURP ya está registrada en tu empresa', // @pest-mutate-ignore: RemoveArrayItem
        'rfc' => 'Este RFC ya está registrado en tu empresa', // @pest-mutate-ignore: RemoveArrayItem
        'nss' => 'Este NSS ya está registrado en tu empresa', // @pest-mutate-ignore: RemoveArrayItem
    ];

    private const array INVALID = [
        'curp' => 'La CURP no tiene un formato válido', // @pest-mutate-ignore: RemoveArrayItem
        'rfc' => 'El RFC no tiene un formato válido', // @pest-mutate-ignore: RemoveArrayItem
        'nss' => 'El NSS no tiene un formato válido', // @pest-mutate-ignore: RemoveArrayItem
    ];

    public function __construct(private IdentityDocuments $documents) {}

    /** @throws ValidationException on the document Organization refused, or on `gender_confirmed` when a good CURP came without the answer. */
    public function handle(OnboardingFile $file, IdentityDocumentsData $documents, ?bool $genderConfirmed, ?MaritalStatus $maritalStatus, ?string $nationality, ?string $address): void
    {
        $confirmed = DB::transaction(function () use ($file, $documents, $genderConfirmed, $maritalStatus, $nationality, $address): ?bool {
            $outcome = $this->documents->record($file->employee_id, $documents);

            if ($outcome->status !== 'saved') {
                $field = $outcome->field ?? 'curp';

                throw ValidationException::withMessages([$field => ($outcome->status === 'duplicate' ? self::DUPLICATE : self::INVALID)[$field] ?? self::INVALID['curp']]);
            }

            // Asked only of a CURP that is well formed: before that, the page cannot show what it says (and nothing is kept).
            if ($documents->curp !== null && $genderConfirmed === null) {
                throw ValidationException::withMessages(['gender_confirmed' => 'Díganos si el sexo de su CURP es correcto.']);
            }

            $contract = EmploymentContract::query()->createOrFirst(['onboarding_file_id' => $file->id], ['tenant_id' => $file->tenant_id]);
            $contract->update([
                'marital_status' => $maritalStatus?->value, 'nationality' => $nationality, 'address' => $address,
                'gender_confirmed' => $genderConfirmed ?? $contract->gender_confirmed,
            ]);

            return $contract->gender_confirmed;
        });

        Log::info('onboarding.identity_saved', ['file_id' => $file->id, 'gender_confirmed' => $confirmed]);
    }
}

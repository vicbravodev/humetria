<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Modules\Attendance\Exceptions\AgreementOutdated;
use App\Modules\Attendance\Models\AgreementAcceptance;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Records that a person accepted the version of the agreement they read, and when (criterio 5.1): before their first mark, and
 * again when the text changes. Signed by exactly one of the acta of their signature (spec «Firma por documento» §7, with their
 * key or at the center's tablet), or, as before the actas (the demo's story), the key or the badge and PIN alone. Only the
 * current version: a person who read an older one reads the new one first. Accepting a version again keeps the first acceptance.
 */
final readonly class AcceptAgreement
{
    public function __construct(private CurrentTenant $tenant, private CurrentAgreement $agreement) {}

    /**
     * @throws AgreementOutdated when `$version` is not the company's current agreement
     * @throws InvalidArgumentException unless exactly one of a key, a badge or an acta signed it
     */
    public function handle(string $employeeId, ?string $credentialId, int $version, ?string $badgeId = null, ?string $signatureId = null): AgreementAcceptance
    {
        $signer = array_filter(['key_id' => $credentialId, 'badge_id' => $badgeId, 'signature_id' => $signatureId], fn (?string $id): bool => $id !== null);

        if (count($signer) !== 1) {
            throw new InvalidArgumentException('An acceptance is signed by one of a key, a badge or an acta.');
        }

        $agreement = $this->agreement->get();

        if ($agreement->version !== $version) {
            throw new AgreementOutdated;
        }

        $accepted = AgreementAcceptance::query()->where('employee_id', $employeeId)->where('agreement_id', $agreement->id)->first();

        if ($accepted !== null) {
            return $accepted;
        }

        $acceptance = AgreementAcceptance::query()->create([
            'tenant_id' => $this->tenant->id(),
            'agreement_id' => $agreement->id,
            'employee_id' => $employeeId,
            'credential_id' => $credentialId,
            'badge_id' => $badgeId,
            'signature_id' => $signatureId,
            'accepted_at' => CarbonImmutable::now(),
        ]);

        Log::info('attendance.agreement_accepted', ['acceptance_id' => $acceptance->id, 'employee_id' => $employeeId, ...$signer, 'version' => $version]);

        return $acceptance;
    }
}

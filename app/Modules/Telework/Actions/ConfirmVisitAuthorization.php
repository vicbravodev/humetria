<?php

declare(strict_types=1);

namespace App\Modules\Telework\Actions;

use App\Modules\Telework\Enums\TeleworkerStatus;
use App\Modules\Telework\Models\Teleworker;
use App\Modules\Telework\Models\VisitAuthorization;
use App\Modules\Telework\Models\Workplace;
use App\Modules\Telework\Support\OpenedPortal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The person authorizes the visit from their portal: the time and the address they confirmed from are kept as evidence
 * (like an acknowledgement, designer decision 6). The address can be unknown (null); it is never logged. A cancelled request is gone for the person.
 * Signed with a stroke and their key (spec «Firma por documento» §7), the acta goes with it and no address is kept.
 */
final readonly class ConfirmVisitAuthorization
{
    /**
     * @throws ModelNotFoundException when the authorization is not for one of this person's workplaces, or was cancelled.
     * @throws ValidationException when it was already given.
     */
    public function handle(OpenedPortal $portal, string $authorizationId, ?string $ip): void
    {
        $this->confirm($portal->teleworkerId ?? throw new ModelNotFoundException, $authorizationId, $ip, null);
    }

    /**
     * The same, for the person by their employee id while they telework, with the acta of their signature.
     *
     * @throws ModelNotFoundException when the person does not telework, or as `handle()`.
     * @throws ValidationException as `handle()`.
     */
    public function byEmployee(string $employeeId, string $authorizationId, ?string $ip, ?string $signatureId = null): void
    {
        $teleworker = Teleworker::query()->where('employee_id', $employeeId)->where('status', '!=', TeleworkerStatus::Ended)->firstOrFail(['id']);

        $this->confirm($teleworker->id, $authorizationId, $ip, $signatureId);
    }

    private function confirm(string $teleworkerId, string $authorizationId, ?string $ip, ?string $signatureId): void
    {
        DB::transaction(function () use ($teleworkerId, $authorizationId, $ip, $signatureId): void {
            $authorization = VisitAuthorization::query()
                ->whereNull('cancelled_at')
                ->whereIn('workplace_id', Workplace::query()->where('teleworker_id', $teleworkerId)->whereNull('retired_at')->select('id'))
                ->lockForUpdate()
                ->findOrFail($authorizationId);

            if ($authorization->authorized()) {
                throw ValidationException::withMessages(['visit' => 'Esta visita ya está autorizada.']);
            }

            $authorization->forceFill(['confirmed_at' => now(), 'confirmed_ip' => $ip, 'signature_id' => $signatureId])->save();

            Log::info('telework.visit_authorization_confirmed', ['visit_authorization_id' => $authorization->id, 'workplace_id' => $authorization->workplace_id]
                + ($signatureId === null ? [] : ['signature_id' => $signatureId]));
        });
    }
}

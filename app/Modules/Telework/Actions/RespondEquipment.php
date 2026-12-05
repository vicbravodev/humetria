<?php

declare(strict_types=1);

namespace App\Modules\Telework\Actions;

use App\Actions\RecordAudit;
use App\Modules\Telework\Enums\EquipmentStatus;
use App\Modules\Telework\Enums\TeleworkerStatus;
use App\Modules\Telework\Models\EquipmentItem;
use App\Modules\Telework\Models\Teleworker;
use App\Modules\Telework\Support\OpenedPortal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The person confirms they received an item of equipment, or refuses it justifying the reason (criterio C-22, numeral
 * 10.3 obs. a 5.7). The time and the address stay as evidence, never in a log; the reason neither. Answered once: an
 * item that is not theirs does not exist for them.
 */
final readonly class RespondEquipment
{
    public function __construct(private RecordAudit $audit) {}

    /**
     * @throws ModelNotFoundException when the item was not delivered to this person.
     * @throws ValidationException when it was already answered, or a refusal has no reason.
     */
    public function handle(OpenedPortal $portal, string $itemId, bool $received, ?string $reason, ?string $ip): void
    {
        $this->respond($portal->teleworkerId ?? throw new ModelNotFoundException, $itemId, $received, $reason, $ip, null);
    }

    /**
     * The same, for the person by their employee id while they telework, with the acta of the answer they signed (spec
     * «Firma por documento» §7): then no address is kept.
     *
     * @throws ModelNotFoundException when the person does not telework, or as `handle()`.
     * @throws ValidationException as `handle()`.
     */
    public function byEmployee(string $employeeId, string $itemId, bool $received, ?string $reason, ?string $ip, ?string $signatureId = null): void
    {
        $teleworker = Teleworker::query()->where('employee_id', $employeeId)->where('status', '!=', TeleworkerStatus::Ended)->firstOrFail(['id']);

        $this->respond($teleworker->id, $itemId, $received, $reason, $ip, $signatureId);
    }

    private function respond(string $teleworkerId, string $itemId, bool $received, ?string $reason, ?string $ip, ?string $signatureId): void
    {
        $reason = $received ? null : trim($reason ?? '');

        DB::transaction(function () use ($teleworkerId, $itemId, $received, $reason, $ip, $signatureId): void {
            $item = EquipmentItem::query()->where('teleworker_id', $teleworkerId)->lockForUpdate()->findOrFail($itemId);

            if ($item->status !== EquipmentStatus::Pending) {
                throw ValidationException::withMessages(['equipment' => 'Ya respondió sobre este artículo.']);
            }

            if ($reason === '') {
                throw ValidationException::withMessages(['reason' => 'Escriba el motivo por el que no lo acepta.']);
            }

            $status = $received ? EquipmentStatus::Received : EquipmentStatus::Refused;
            $item->forceFill(['status' => $status, 'refusal_reason' => $reason, 'responded_at' => now(), 'responded_ip' => $ip, 'signature_id' => $signatureId])->save();

            $record = ['equipment_id' => $item->id, 'teleworker_id' => $item->teleworker_id, 'status' => $status->value] + ($signatureId === null ? [] : ['signature_id' => $signatureId]);
            $this->audit->handle('telework.equipment_responded', $item, $record);
            Log::info('telework.equipment_responded', $record);
        });
    }
}

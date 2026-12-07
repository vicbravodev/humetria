<?php

declare(strict_types=1);

namespace App\Modules\Telework\Actions;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Telework\Enums\AckChannel;
use App\Modules\Telework\Models\Acknowledgement;
use App\Modules\Telework\Models\TeleworkDocument;
use App\Modules\Telework\Support\OpenedPortal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * A person confirms they read a document version they were asked for: the time and the address they confirmed from stay
 * as evidence (designer decision 6), never in a log. An employee confirms from their portal; a Comisión member in the
 * panel. Signed (spec «Firma por documento» §7), it keeps its acta's id and no address: the acta says how. A request that is
 * not theirs does not exist; a second confirmation, or one of a version already superseded, is refused and changes nothing.
 */
final readonly class Acknowledge
{
    public function __construct(private Roster $roster) {}

    /**
     * @throws ModelNotFoundException when the document was not asked of this person.
     * @throws ValidationException when it was already confirmed.
     */
    public function handle(OpenedPortal $portal, string $documentId, ?string $ip): void
    {
        $this->byEmployee($portal->employeeId, $documentId, $ip);
    }

    /**
     * @throws ModelNotFoundException when the document was not asked of this person.
     * @throws ValidationException when it was already confirmed, or the version is no longer in force where they work.
     */
    public function byEmployee(string $employeeId, string $documentId, ?string $ip, ?string $signatureId = null): void
    {
        $this->confirm(['employee_id' => $employeeId], $documentId, AckChannel::Portal, $ip, $signatureId);
    }

    /**
     * @throws ModelNotFoundException when the document was not asked of this user.
     * @throws ValidationException when it was already confirmed.
     */
    public function inPanel(int $userId, string $documentId, ?string $ip, ?string $signatureId = null): void
    {
        $this->confirm(['user_id' => $userId], $documentId, AckChannel::Panel, $ip, $signatureId);
    }

    /** @param array{employee_id: string}|array{user_id: int} $person */
    private function confirm(array $person, string $documentId, AckChannel $channel, ?string $ip, ?string $signatureId): void
    {
        DB::transaction(function () use ($person, $documentId, $channel, $ip, $signatureId): void {
            $request = Acknowledgement::query()->where('document_id', $documentId)->where($person)->lockForUpdate()->firstOrFail();

            // An employee confirms what is in force in the center they work in now, not what was asked of them in one they left.
            $center = isset($person['employee_id']) ? ($this->roster->find($person['employee_id'])->workCenterId ?? '') : null;

            if (! TeleworkDocument::query()->inForce()->when($center !== null, fn ($query) => $query->where('work_center_id', $center))->whereKey($documentId)->exists()) {
                throw ValidationException::withMessages(['document' => 'Esta versión ya no está vigente: hay una más reciente.']);
            }

            if ($request->acknowledged_at !== null) {
                throw ValidationException::withMessages(['document' => 'Ya confirmó este documento.']);
            }

            $request->forceFill(['channel' => $channel, 'acknowledged_at' => now(), 'ip' => $ip, 'signature_id' => $signatureId])->save();

            Log::info('telework.acknowledged', ['document_id' => $documentId, ...$person, 'channel' => $channel->value, ...($signatureId === null ? [] : ['signature_id' => $signatureId])]);
        });
    }
}

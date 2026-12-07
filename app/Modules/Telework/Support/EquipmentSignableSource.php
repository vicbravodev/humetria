<?php

declare(strict_types=1);

namespace App\Modules\Telework\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Telework\Actions\RespondEquipment;
use App\Modules\Telework\Enums\EquipmentStatus;
use App\Modules\Telework\Enums\TeleworkerStatus;
use App\Modules\Telework\Models\EquipmentItem;
use App\Modules\Telework\Models\Teleworker;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The person's answer about an item of equipment delivered to them (criterio C-22) as a document to sign (spec «Firma por
 * documento» §7): the item (its id is the reference) while it waits for the answer, delivered to the person while they
 * telework and still work there, in a company with NOM-037. The text is the answer: «Recibí …» or «No recibo …» with the
 * reason, which is required and at most 500 characters. The person chooses it in their portal first (`choose()`, kept in
 * their session, never in an address); it is kept on the item only when the acta is. From the phone, never at the tablet.
 */
final readonly class EquipmentSignableSource implements SignableSource
{
    public const string KIND = 'telework.equipment';

    public const int REASON_MAX = 500;

    /** The answers chosen in this session and not signed yet: item id => answer. */
    private const string CHOSEN = 'telework.equipment_answers';

    public function __construct(
        private Roster $roster,
        private Companies $companies,
        private RespondEquipment $respond,
        private Session $session,
    ) {}

    public function kinds(): array
    {
        return [self::KIND];
    }

    /** Remembers the answer the person chose for the item, to sign it next. */
    public function choose(string $itemId, bool $received, ?string $reason): void
    {
        $this->session->put(self::CHOSEN.'.'.$itemId, $received ? ['received' => true] : ['received' => false, 'reason' => trim($reason ?? '')]);
    }

    /** Without an answer, the one the person chose in their portal. */
    public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
    {
        if ($kind !== self::KIND || $signer->employeeId === null || preg_match(Signer::UUID, $reference) !== 1) {
            return null;
        }

        $chosen = $this->session->get(self::CHOSEN.'.'.$reference);
        $answer = self::answer($answer === [] && is_array($chosen) ? $chosen : $answer);
        $item = $answer === null ? null : $this->waiting($signer->employeeId)->find($reference);

        return $item === null ? null : $this->document($item, $signer->employeeId, $answer);
    }

    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
    {
        $answer = self::answer($document->answer);

        // Answered in between, or no longer theirs: the acta is not kept.
        try {
            $this->respond->byEmployee($signer->employeeId ?? throw new ModelNotFoundException, $document->reference, $answer['received'] ?? throw new ModelNotFoundException, $answer['reason'] ?? null, null, $signatureId);
        } catch (ValidationException|ModelNotFoundException) {
            return false;
        }

        $this->session->forget(self::CHOSEN.'.'.$document->reference);

        return true;
    }

    /** Nothing to sign until the person chooses their answer, in their portal, where the item waits for them. */
    public function pendingFor(Signer $signer): array
    {
        return [];
    }

    public function pendingCount(): int
    {
        return $this->companies->current()->stopped('nom037') ? 0 : EquipmentItem::query()->where('status', EquipmentStatus::Pending)
            ->whereIn('teleworker_id', Teleworker::query()->where('status', '!=', TeleworkerStatus::Ended)->select('id'))->count();
    }

    public function ability(): string
    {
        return 'view-telework';
    }

    /** Someone else's acta, to whoever manages telework, as the person's equipment is read. */
    public function mayPrint(string $kind, string $reference, int $userId): bool
    {
        return $kind === self::KIND && preg_match(Signer::UUID, $reference) === 1 && EquipmentItem::query()->whereKey($reference)->exists() && Gate::allows('manage-telework');
    }

    /**
     * The answer as it is signed: received, or refused with its reason (trimmed, required, at most 500); null otherwise.
     *
     * @param  array<array-key, mixed>  $answer
     * @return array{received: true}|array{received: false, reason: string}|null
     */
    private static function answer(array $answer): ?array
    {
        $received = $answer['received'] ?? null;
        $reason = is_string($answer['reason'] ?? null) ? trim($answer['reason']) : '';

        return match (true) {
            $received === true => ['received' => true],
            $received === false && $reason !== '' && mb_strlen($reason) <= self::REASON_MAX => ['received' => false, 'reason' => $reason],
            default => null,
        };
    }

    /**
     * The item as the person signs their answer, while they still work there and the company uses NOM-037.
     *
     * @param  array{received: true}|array{received: false, reason: string}  $answer
     */
    private function document(EquipmentItem $item, string $employeeId, array $answer): ?SignableDocument
    {
        $company = $this->companies->current();

        if ($company->stopped('nom037') || $this->roster->activeAmong([$employeeId]) === []) {
            return null;
        }

        $article = "{$item->kind->label()} ({$item->description})";
        $text = isset($answer['reason'])
            // The reason as the person wrote it, closed with a period unless it already ends a sentence.
            ? "No recibo {$article}. Motivo: {$answer['reason']}".(preg_match('/[.!?…]$/u', $answer['reason']) === 1 ? '' : '.')
            : "Recibí {$article} el {$item->delivered_on->isoFormat('D [de] MMMM [de] YYYY')}.";
        $page = route('portal.telework.show', $company->slug);

        return new SignableDocument(self::KIND, $item->id, "Equipo entregado · {$item->kind->label()}", $text, null, true, false, $page, $page, $answer);
    }

    /**
     * The items delivered to the person and not answered, while they telework.
     *
     * @return Builder<EquipmentItem>
     */
    private function waiting(string $employeeId): Builder
    {
        return EquipmentItem::query()->where('status', EquipmentStatus::Pending)
            ->whereIn('teleworker_id', Teleworker::query()->where('employee_id', $employeeId)->where('status', '!=', TeleworkerStatus::Ended)->select('id'));
    }
}

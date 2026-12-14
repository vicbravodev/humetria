<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Expenses\Data\CfdiBreakdown;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\SatStatus;
use Carbon\CarbonImmutable;
use Database\Factories\Expenses\ExpenseLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A line of a request (diseño §5.2): estimated in an advance, actual (what was spent, with its receipt) in its proof and in a
 * reimbursement. With a CFDI it keeps what the invoice says and what the SAT answered; without one it is not deductible.
 * Above the cap of its category it is marked, never refused; accounting may accept it for its cap (AcceptUpToCap), and then
 * what counts of it is that, never what it claims. The description and the reason of a rejection never reach
 * the logs. How it was paid says whether the person is owed it (C-27). When accounting reviewed it is kept, for how long it
 * may undo that (C-29). What else the invoice says (its taxes, payment, use and concepts) is kept as the reader read it (`cfdi`).
 *
 * @phpstan-import-type Stored from CfdiBreakdown
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $request_id
 * @property LinePhase $phase
 * @property string $category_id
 * @property int $amount_cents
 * @property int|null $accepted_cents
 * @property CarbonImmutable|null $spent_on
 * @property string|null $description
 * @property string|null $overrun_reason
 * @property LineStatus $status
 * @property PaidWith $paid_with
 * @property string|null $rejection_reason
 * @property bool $exceeds_policy
 * @property bool $deductible
 * @property string|null $cfdi_uuid
 * @property string|null $issuer_rfc
 * @property string|null $issuer_name
 * @property string|null $receiver_rfc
 * @property int|null $cfdi_total_cents
 * @property Stored|null $cfdi
 * @property string|null $xml_path
 * @property string|null $pdf_path
 * @property string|null $photo_path
 * @property SatStatus|null $sat_status
 * @property CarbonImmutable|null $sat_checked_at
 * @property string|null $receipt_sha256
 * @property CarbonImmutable|null $voided_at
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'request_id', 'phase', 'category_id', 'amount_cents', 'accepted_cents', 'spent_on', 'description', 'overrun_reason', 'status', 'rejection_reason', 'paid_with', 'exceeds_policy', 'deductible', 'cfdi_uuid', 'issuer_rfc', 'issuer_name', 'receiver_rfc', 'cfdi_total_cents', 'cfdi', 'xml_path', 'pdf_path', 'photo_path', 'sat_status', 'sat_checked_at', 'voided_at', 'reviewed_at'])]
#[UseFactory(ExpenseLineFactory::class)]
final class ExpenseLine extends Model
{
    /** @use HasFactory<ExpenseLineFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    protected $attributes = ['status' => 'pending', 'paid_with' => 'own', 'exceeds_policy' => false, 'deductible' => false];

    /** What counts of a line accepted, in SQL: what accounting recognized of it, all it claims unless accepted up to its cap. */
    public const string RECOGNIZED = 'coalesce(accepted_cents, amount_cents)';

    /** What counts of it once accepted: all it claims, or the cap it was accepted up to. */
    public function recognizedCents(): int
    {
        return $this->accepted_cents ?? $this->amount_cents;
    }

    /**
     * What a request adds up without invoice (C-17), but `$exceptId`: what was spent and is still claimed, neither voided nor
     * rejected (a rejected receipt counts again once replaced). What the company wallet paid never counts (C-27), nor what
     * still waits for its receipt: nobody knows yet whether an invoice comes.
     */
    public static function withoutInvoiceIn(string $requestId, ?string $exceptId = null): int
    {
        return self::sumWithoutInvoice(self::withoutInvoice($requestId)->when($exceptId !== null, fn ($lines) => $lines->whereKeyNot($exceptId)));
    }

    /**
     * What its request adds up without invoice before `$line`, in the order its lines are read (spent_on, created_at, id):
     * the cap of the request is passed by the line that goes past it, never by one before, whatever order the receipts came in.
     */
    public static function withoutInvoiceBefore(self $line): int
    {
        return self::sumWithoutInvoice(self::withoutInvoice($line->request_id)
            ->whereRaw('(spent_on, created_at, id) < (?, ?, ?)', [$line->spent_on?->toDateString(), $line->created_at->format('Y-m-d H:i:s.u'), $line->id]));
    }

    /** What a request adds up without invoice before a line not kept yet, spent on `$spentOn`: it goes last of its day. */
    public static function withoutInvoiceUpTo(string $requestId, CarbonImmutable $spentOn): int
    {
        return self::sumWithoutInvoice(self::withoutInvoice($requestId)->where('spent_on', '<=', $spentOn->toDateString()));
    }

    /** @return Builder<self> */
    private static function withoutInvoice(string $requestId): Builder
    {
        return self::query()->where('request_id', $requestId)->where('phase', LinePhase::Actual)
            ->whereNull('cfdi_uuid')->where(fn ($ticket) => $ticket->whereNotNull('pdf_path')->orWhereNotNull('photo_path'))
            ->where('paid_with', '!=', PaidWith::CompanyWallet)->whereNull('voided_at')->where('status', '!=', LineStatus::Rejected);
    }

    /** @param Builder<self> $lines */
    private static function sumWithoutInvoice(Builder $lines): int
    {
        return array_sum($lines->get(['amount_cents'])->map(fn (self $line): int => $line->amount_cents)->all());
    }

    /** Voids the lines of a request rejected or cancelled: their invoices are free to prove another line (criterio C-08). */
    public static function voidOf(string $requestId): void
    {
        self::query()->where('request_id', $requestId)->whereNull('voided_at')->update(['voided_at' => now()]);
    }

    /** What else its invoice says, as the reader read it; null without one (or kept before it was read so). */
    public function breakdown(): ?CfdiBreakdown
    {
        return $this->cfdi === null ? null : CfdiBreakdown::fromArray($this->cfdi);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'phase' => LinePhase::class,
            'status' => LineStatus::class,
            'paid_with' => PaidWith::class,
            'sat_status' => SatStatus::class,
            'amount_cents' => 'integer',
            'accepted_cents' => 'integer',
            'cfdi_total_cents' => 'integer',
            'cfdi' => 'array',
            'spent_on' => 'immutable_date',
            'exceeds_policy' => 'boolean',
            'deductible' => 'boolean',
            'sat_checked_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
        ];
    }
}

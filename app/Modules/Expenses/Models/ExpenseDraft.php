<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Expenses\Data\CfdiBreakdown;
use Carbon\CarbonImmutable;
use Database\Factories\Expenses\ExpenseDraftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What a person spent and keeps before asking for it («Por enviar»): only they see it, never their manager, accounting or
 * Humi. Its receipt may wait; once it has an invoice, the invoice is held for the whole company, as a line holds it. Sent,
 * it becomes a line of a request with its same id, and this row goes. `touched_at` is the last time the person changed it:
 * the cleanup of 90 days counts from it, never from `updated_at`. The description and the reason never reach the logs.
 *
 * @phpstan-import-type Stored from CfdiBreakdown
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $category_id
 * @property int $amount_cents
 * @property CarbonImmutable $spent_on
 * @property string|null $description
 * @property string|null $overrun_reason
 * @property bool $exceeds_policy
 * @property bool $deductible
 * @property string|null $cfdi_uuid
 * @property string|null $issuer_rfc
 * @property string|null $issuer_name
 * @property string|null $receiver_rfc
 * @property int|null $cfdi_total_cents
 * @property Stored|null $cfdi
 * @property string|null $receipt_sha256
 * @property string|null $xml_path
 * @property string|null $pdf_path
 * @property string|null $photo_path
 * @property CarbonImmutable $touched_at
 * @property CarbonImmutable|null $prune_warned_at
 * @property CarbonImmutable|null $leave_noticed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'employee_id', 'category_id', 'amount_cents', 'spent_on', 'description', 'overrun_reason', 'exceeds_policy', 'deductible', 'cfdi_uuid', 'issuer_rfc', 'issuer_name', 'receiver_rfc', 'cfdi_total_cents', 'cfdi', 'receipt_sha256', 'xml_path', 'pdf_path', 'photo_path', 'touched_at', 'prune_warned_at', 'leave_noticed_at'])]
#[UseFactory(ExpenseDraftFactory::class)]
final class ExpenseDraft extends Model
{
    /** @use HasFactory<ExpenseDraftFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /** The most expenses a person keeps to ask for later: it bounds their room and what one person can pile up. */
    public const int MOST_PENDING = 50;

    protected $attributes = ['exceeds_policy' => false, 'deductible' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'cfdi_total_cents' => 'integer',
            'cfdi' => 'array',
            'spent_on' => 'immutable_date',
            'exceeds_policy' => 'boolean',
            'deductible' => 'boolean',
            'touched_at' => 'immutable_datetime',
            'prune_warned_at' => 'immutable_datetime',
            'leave_noticed_at' => 'immutable_datetime',
        ];
    }
}

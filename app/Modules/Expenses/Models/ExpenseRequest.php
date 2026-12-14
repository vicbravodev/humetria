<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\MatchesManyIds;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\OverdueResolution;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SettledBy;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\Expenses\ExpenseRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * What a person asks for (diseño §5.1): an advance or a reimbursement, with its reason, its dates and the sum of its lines.
 * `required_levels` is frozen when it is asked; `current_level` is the step in progress, from 1, the level its next
 * approval is taken at; `approver_employee_id` is who has that step (none once it left the managers). The reason never
 * reaches the logs.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property RequestKind $kind
 * @property RequestStatus $status
 * @property string $reason
 * @property string|null $project_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property int $amount_cents
 * @property int $required_levels
 * @property int $current_level
 * @property string|null $approver_employee_id
 * @property CarbonImmutable $step_started_on
 * @property CarbonImmutable|null $owner_alerted_at
 * @property int|null $released_cents
 * @property CarbonImmutable|null $released_at
 * @property CarbonImmutable|null $proof_due_on
 * @property int|null $returned_cents
 * @property string|null $parent_request_id
 * @property CarbonImmutable|null $proof_reminded_at
 * @property CarbonImmutable|null $overdue_at
 * @property OverdueResolution|null $overdue_resolution
 * @property CarbonImmutable|null $settled_at
 * @property SettledBy|null $settled_by
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'employee_id', 'kind', 'status', 'reason', 'project_id', 'starts_on', 'ends_on', 'amount_cents', 'required_levels', 'current_level', 'approver_employee_id', 'step_started_on', 'owner_alerted_at', 'released_cents', 'released_at', 'proof_due_on', 'proof_reminded_at', 'returned_cents', 'parent_request_id', 'overdue_at', 'overdue_resolution', 'settled_at', 'settled_by', 'cancelled_at'])]
#[UseFactory(ExpenseRequestFactory::class)]
final class ExpenseRequest extends Model
{
    /** @use HasFactory<ExpenseRequestFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, MatchesManyIds;

    /**
     * Where it goes once nobody of its managers is left to take it: an advance to have its money released, a reimbursement
     * to the review of its receipts, and the reimbursement of what an advance did not cover approved, its receipts already
     * accepted by accounting.
     */
    public function afterManagers(): RequestStatus
    {
        return $this->parent_request_id === null ? RequestStatus::withAccounting($this->kind) : RequestStatus::Approved;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => RequestKind::class,
            'status' => RequestStatus::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'amount_cents' => 'integer',
            'required_levels' => 'integer',
            'current_level' => 'integer',
            'step_started_on' => 'immutable_date',
            'owner_alerted_at' => 'immutable_datetime',
            'released_cents' => 'integer',
            'released_at' => 'immutable_datetime',
            'proof_due_on' => 'immutable_date',
            'returned_cents' => 'integer',
            'proof_reminded_at' => 'immutable_datetime',
            'overdue_at' => 'immutable_datetime',
            'overdue_resolution' => OverdueResolution::class,
            'settled_at' => 'immutable_datetime',
            'settled_by' => SettledBy::class,
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** How the person and the panel read where it stands: an advance overdue and unresolved is «Vencido», as its tab counts it. */
    public function statusLabel(): string
    {
        return $this->isOverdue() ? 'Vencido' : $this->status->labelFor($this->kind);
    }

    /**
     * An advance past its day without its proof and not resolved yet (diseño §5.6): never sent, or sent and waiting on the
     * person, with a receipt rejected and none left for accounting to review (final ruling #2).
     */
    public function isOverdue(): bool
    {
        return $this->overdue_at !== null && $this->overdue_resolution === null && match ($this->status) {
            RequestStatus::Released => true,
            RequestStatus::InReview => array_key_exists('waiting_on_the_person', $this->getAttributes())
                ? $this->getAttributes()['waiting_on_the_person'] === true
                : self::query()->whereKey($this->id)->where(fn (Builder $query) => self::waitingOnThePerson($query))->exists(),
            default => false,
        };
    }

    /**
     * The overdue advances not resolved yet, as `isOverdue()` says it of one.
     *
     * @param  Builder<self>  $requests
     * @return Builder<self>
     */
    public static function whereOverdue(Builder $requests): Builder
    {
        return $requests->whereNotNull('overdue_at')->whereNull('overdue_resolution')
            ->where(fn (Builder $query) => $query->where('status', RequestStatus::Released)
                ->orWhere(fn (Builder $review) => self::waitingOnThePerson($review->where('status', RequestStatus::InReview))));
    }

    /**
     * What waits on accounting: an advance to release, and a review while it has a receipt left for accounting to look at.
     *
     * @param  Builder<self>  $requests
     * @return Builder<self>
     */
    public static function whereWaitingOnAccounting(Builder $requests): Builder
    {
        return $requests->where(fn (Builder $query) => $query->where('status', RequestStatus::AwaitingAccounting)
            ->orWhere(fn (Builder $review) => $review->where('status', RequestStatus::InReview)->whereExists(self::actualLines(LineStatus::Pending))));
    }

    /**
     * A review with a receipt rejected and none left for accounting: it waits on the person to replace or take it out.
     *
     * @param  Builder<self>  $requests
     * @return Builder<self>
     */
    public static function waitingOnThePerson(Builder $requests): Builder
    {
        return $requests->whereExists(self::actualLines(LineStatus::Rejected))->whereNotExists(self::actualLines(LineStatus::Pending));
    }

    /**
     * Reads with each request of a page whether it would wait on the person, as `waitingOnThePerson()` says it, so a list
     * tells «Vencido» without one query per row.
     *
     * @param  Builder<self>  $requests
     * @return Builder<self>
     */
    public static function withWaitingOnThePerson(Builder $requests): Builder
    {
        // `select true where …` is true when it waits on the person, null when it does not.
        $waiting = $requests->getQuery()->newQuery()->selectRaw('true')
            ->whereExists(self::actualLines(LineStatus::Rejected))->whereNotExists(self::actualLines(LineStatus::Pending));

        return $requests->select('expense_requests.*')->selectSub($waiting, 'waiting_on_the_person');
    }

    /** @return Closure(QueryBuilder): QueryBuilder the actual lines in `$status` of the request of the outer query */
    private static function actualLines(LineStatus $status): Closure
    {
        return fn (QueryBuilder $line): QueryBuilder => $line->from('expense_lines')
            ->whereColumn('expense_lines.request_id', 'expense_requests.id')
            ->whereColumn('expense_lines.tenant_id', 'expense_requests.tenant_id')
            ->where('expense_lines.phase', LinePhase::Actual->value)
            ->where('expense_lines.status', $status->value);
    }
}

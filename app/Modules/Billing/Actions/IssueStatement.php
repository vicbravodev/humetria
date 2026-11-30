<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Actions\RecordAudit;
use App\Models\User;
use App\Modules\Billing\Enums\StatementStatus;
use App\Modules\Billing\Exceptions\InvalidStatement;
use App\Modules\Billing\Models\Statement;
use App\Modules\Billing\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class IssueStatement
{
    public function __construct(private RecordAudit $recordAudit) {}

    /**
     * Issues a draft: from then on the statement and its lines are immutable (the database refuses any change), and a
     * correction is another statement. A draft made before the plan changed (an increase applies at once) is refused, so it is
     * discarded and made again at the plan the company has. It changes nothing of the company's access: that is Tenancy's.
     *
     * @throws InvalidStatement
     */
    public function handle(Statement $statement, User $issuer): Statement
    {
        return DB::transaction(function () use ($statement, $issuer): Statement {
            $locked = Statement::query()->lockForUpdate()->findOrFail($statement->id);

            if ($locked->status !== StatementStatus::Draft) {
                throw new InvalidStatement('statement', 'Este estado de cuenta ya está emitido.');
            }

            if ($this->stale($locked)) {
                throw new InvalidStatement('statement', 'El plan de la empresa cambió desde que se hizo este borrador: descártalo y vuelve a generarlo.');
            }

            $locked->update(['status' => StatementStatus::Issued, 'issued_at' => now(), 'issued_by' => $issuer->id]);

            Log::info('billing.statement_issued', ['tenant_id' => $locked->tenant_id, 'period' => $locked->period_start->format('Y-m'), 'total_cents' => $locked->total_cents]);
            $this->recordAudit->handle('billing.statement_issued', $locked, [
                'tenant_id' => $locked->tenant_id,
                'billing_account_id' => $locked->billing_account_id,
                'period' => $locked->period_start->format('Y-m'),
                'total_cents' => $locked->total_cents,
            ]);

            return $locked;
        });
    }

    /** Whether the plan the draft was quoted with is no longer the company's: what the snapshot froze against the subscription now. */
    private function stale(Statement $statement): bool
    {
        $id = $statement->snapshot['subscription_id'] ?? null;
        $subscription = is_string($id) ? Subscription::query()->whereKey($id)->first()?->asOf($statement->period_start) : null;

        if ($subscription === null) {
            return false;
        }

        $now = [
            'plan' => $subscription->plan->value,
            'profile' => $subscription->profile->value,
            'seats' => $subscription->seats,
            'centers' => $subscription->centers,
            'negotiated_price_cents' => $subscription->negotiatedPriceOn($statement->period_start),
        ];

        $then = array_intersect_key($statement->snapshot, $now);
        // The snapshot is jsonb: its keys come back in the database's order, not in the one they were written in.
        ksort($then);
        ksort($now);

        return $then !== $now;
    }
}

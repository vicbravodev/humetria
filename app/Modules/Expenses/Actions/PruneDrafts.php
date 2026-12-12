<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Support\DraftRetention;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The nightly cleanup of what people keep to ask for later, in every company (plan «Por enviar», §5, P5): an expense the
 * person has not changed in 90 days goes, with its files and their room, never before 7 days after the person was warned.
 * The warning is marked once, with no change to when the person last touched it, and goes at 8 in the morning. Each person
 * is cleaned up in a transaction of their own under their lock: what they send, move or change at that moment is read again
 * under it and stays, and the files go only once the rows are gone for good. Running it again changes nothing.
 */
final readonly class PruneDrafts
{
    public function __construct(private Companies $companies, private ReceiptFiles $files, private ExpenseNotifier $notifier) {}

    /**
     * @return array{warned: int, pruned: int}
     */
    public function handle(): array
    {
        $done = ['warned' => 0, 'pruned' => 0];
        $companies = ExpenseDraft::query()->withoutGlobalScopes()->distinct()->orderBy('tenant_id')->pluck('tenant_id');

        foreach ($companies as $tenantId) {
            try {
                // Each in its own company, as the system.
                Context::scope(function () use ($tenantId, &$done): void {
                    if (is_string($tenantId)) {
                        $this->companies->enter($tenantId);

                        foreach (ExpenseDraft::query()->distinct()->orderBy('employee_id')->pluck('employee_id') as $employeeId) {
                            if (is_string($employeeId)) {
                                $tidied = $this->tidy($tenantId, $employeeId);
                                $done['warned'] += $tidied['warned'];
                                $done['pruned'] += $tidied['pruned'];
                            }
                        }
                    }
                }, ['user_id' => null]);
            } catch (Throwable $failure) {
                // One company's failure never keeps the others' expenses from being cleaned up.
                report($failure);
            }
        }

        Log::info('expenses.drafts_cleaned', $done);

        return $done;
    }

    /**
     * @return array{warned: int, pruned: int}
     */
    private function tidy(string $tenantId, string $employeeId): array
    {
        [$warned, $gone] = DB::transaction(function () use ($employeeId): array {
            PersonLock::of($employeeId);
            $mine = fn (): Builder => ExpenseDraft::query()->where('employee_id', $employeeId);

            $gone = $mine()->where('touched_at', '<', DraftRetention::daysAgo(DraftRetention::KEPT_DAYS))
                ->where('prune_warned_at', '<', DraftRetention::daysAgo(DraftRetention::NOTICE_DAYS))
                ->get(['id', 'xml_path', 'pdf_path', 'photo_path']);
            ExpenseDraft::query()->whereKey($gone->modelKeys())->delete();

            // Without timestamps: the warning is no change of the person's, and `touched_at` keeps counting.
            $warned = $mine()->whereNull('prune_warned_at')->where('touched_at', '<', DraftRetention::daysAgo(DraftRetention::KEPT_DAYS - DraftRetention::NOTICE_DAYS))
                ->toBase()->update(['prune_warned_at' => now()]);

            return [$warned, $gone];
        });

        foreach ($gone as $draft) {
            $this->files->discard(...array_values(array_filter([$draft->xml_path, $draft->pdf_path, $draft->photo_path])));
        }

        if ($gone->isNotEmpty()) {
            Log::info('expenses.drafts_pruned', ['employee_id' => $employeeId, 'count' => $gone->count()]);
        }

        if ($warned > 0) {
            Log::info('expenses.drafts_prune_warned', ['employee_id' => $employeeId, 'count' => $warned]);
            $this->notifier->draftsToPrune($tenantId, $employeeId);
        }

        return ['warned' => $warned, 'pruned' => $gone->count()];
    }
}

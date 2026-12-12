<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Support\DraftRetention;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Organization\Contracts\Roster;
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
 * under it and stays, and the files go only once the rows are gone for good. While Gastos is off for the company or the
 * person's work center nothing is warned or dropped (P6). Running it again changes nothing.
 */
final readonly class PruneDrafts
{
    public function __construct(private Companies $companies, private Roster $roster, private ReceiptFiles $files, private ExpenseNotifier $notifier) {}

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
                        $stopped = $this->companies->enter($tenantId)->stopped('expenses');

                        foreach (ExpenseDraft::query()->distinct()->orderBy('employee_id')->pluck('employee_id') as $employeeId) {
                            if (is_string($employeeId)) {
                                $tidied = $this->tidy($tenantId, $employeeId, $stopped);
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
    private function tidy(string $tenantId, string $employeeId, bool $stopped): array
    {
        [$warned, $pruned, $files] = DB::transaction(function () use ($employeeId, $stopped): array {
            PersonLock::of($employeeId);
            $mine = fn (): Builder => ExpenseDraft::query()->where('employee_id', $employeeId);
            $person = $this->roster->find($employeeId);

            if ($stopped || $person === null || ! ExpenseCenter::query()->where('work_center_id', $person->workCenterId)->exists()) {
                // Frozen (P6): the clock stops, and a warning that may never have reached the person (its job, at 8, sends
                // nothing while frozen) is forgotten, so that once Gastos is back on the person is warned again 7 days ahead.
                $mine()->whereNotNull('prune_warned_at')->toBase()->update(['prune_warned_at' => null]);

                return [0, 0, []];
            }

            $gone = $mine()->where('touched_at', '<', DraftRetention::daysAgo(DraftRetention::KEPT_DAYS))
                ->where('prune_warned_at', '<', DraftRetention::daysAgo(DraftRetention::NOTICE_DAYS))
                ->get(['id', 'xml_path', 'pdf_path', 'photo_path']);
            ExpenseDraft::query()->whereKey($gone->modelKeys())->delete();
            $files = [];

            foreach ($gone as $draft) {
                array_push($files, ...array_filter([$draft->xml_path, $draft->pdf_path, $draft->photo_path]));
            }

            // Without timestamps: the warning is no change of the person's, and `touched_at` keeps counting.
            $warned = $mine()->whereNull('prune_warned_at')->where('touched_at', '<', DraftRetention::daysAgo(DraftRetention::KEPT_DAYS - DraftRetention::NOTICE_DAYS))
                ->toBase()->update(['prune_warned_at' => now()]);

            return [$warned, $gone->count(), $files];
        });

        $this->files->discard(...$files);

        if ($pruned > 0) {
            Log::info('expenses.drafts_pruned', ['employee_id' => $employeeId, 'count' => $pruned]);
        }

        if ($warned > 0) {
            Log::info('expenses.drafts_prune_warned', ['employee_id' => $employeeId, 'count' => $warned]);
            $this->notifier->draftsToPrune($tenantId, $employeeId);
        }

        return ['warned' => $warned, 'pruned' => $pruned];
    }
}

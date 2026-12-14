<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\ExpenseDefaults;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * What the company sets once for Gastos (diseño §5.5). The first time, the starter categories come with it, except the ones
 * whose name the company already uses.
 */
final readonly class SaveSettings
{
    public function __construct(private CurrentTenant $tenant) {}

    public function handle(int $approvalLevels, ?int $thresholdCents, int $escalationBusinessDays, int $proofBusinessDays, bool $blockOpenAdvances, bool $isrCapWarnings, ?int $undoDays): ExpenseSetting
    {
        return DB::transaction(function () use ($approvalLevels, $thresholdCents, $escalationBusinessDays, $proofBusinessDays, $blockOpenAdvances, $isrCapWarnings, $undoDays): ExpenseSetting {
            $setting = ExpenseSetting::query()->updateOrCreate(['tenant_id' => $this->tenant->id()], [
                'approval_levels' => $approvalLevels,
                'threshold_cents' => $thresholdCents,
                'escalation_business_days' => $escalationBusinessDays,
                'proof_business_days' => $proofBusinessDays,
                'block_open_advances' => $blockOpenAdvances,
                'isr_cap_warnings' => $isrCapWarnings,
                'undo_days' => $undoDays,
            ]);

            if ($setting->wasRecentlyCreated) {
                $this->addStarterCategories();
            }

            Log::info('expenses.settings_saved', ['approval_levels' => $approvalLevels, 'isr_cap_warnings' => $isrCapWarnings, 'undo_days' => $undoDays, 'first_time' => $setting->wasRecentlyCreated]);

            return $setting;
        });
    }

    private function addStarterCategories(): void
    {
        $taken = ExpenseCategory::query()->whereNull('archived_at')->pluck('name')->all();

        foreach (ExpenseDefaults::starterCategories() as $name => $prefixes) {
            if (! in_array($name, $taken, true)) {
                ExpenseCategory::query()->create(['tenant_id' => $this->tenant->id(), 'name' => $name, 'sat_prefixes' => $prefixes]);
            }
        }
    }
}

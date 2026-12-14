<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\DraftChanges;
use App\Modules\Expenses\Data\LineFacts;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Support\CenterAccess;
use App\Modules\Expenses\Support\LineTerms;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The person changes an expense they keep to ask for later (plan «Por enviar», §3): its amount (never above the total of
 * its invoice), its category (one in use), its day (never after today in Mexico City), its description and why it went past
 * the policy; its receipt, with AttachDraftReceipt. The mark of the policy is worked out again by what it says now. It
 * counts as the person changing it, so the cleanup of 90 days starts over and any warning of it no longer holds. Frozen
 * while the person's work center has Gastos off. The description and the reason never reach the logs.
 */
final readonly class UpdateDraft
{
    public function __construct(private CenterAccess $access, private PolicyResolver $policies) {}

    /**
     * @throws ModelNotFoundException<ExpenseDraft> when the expense is not one this person keeps
     * @throws RequestRefused center_disabled, amount_not_positive, invoice_short, category_unavailable or spent_on_future
     */
    public function handle(string $draftId, string $employeeId, DraftChanges $changes): ExpenseDraft
    {
        $draft = DB::transaction(function () use ($draftId, $employeeId, $changes): ExpenseDraft {
            PersonLock::of($employeeId);
            $draft = ExpenseDraft::query()->where('employee_id', $employeeId)->findOrFail($draftId);

            if (! $this->access->enabledFor($employeeId)) {
                throw new RequestRefused('center_disabled');
            }

            $amount = $changes->amountCents ?? $draft->amount_cents;
            $categoryId = $changes->categoryId ?? $draft->category_id;
            $this->check($draft, $changes, $amount);
            $terms = $this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms;
            $receipt = $draft->xml_path !== null || $draft->pdf_path !== null || $draft->photo_path !== null;

            $draft->forceFill([
                'amount_cents' => $amount,
                'category_id' => $categoryId,
                'spent_on' => $changes->spentOn?->toDateString() ?? $draft->spent_on->toDateString(),
                'description' => self::written($changes->description, $draft->description),
                'overrun_reason' => self::written($changes->overrunReason, $draft->overrun_reason),
                'exceeds_policy' => LineTerms::flags($terms, new LineFacts($categoryId, $amount, $receipt, $draft->cfdi_uuid !== null), 0)['exceeds'],
                'touched_at' => now(),
                'prune_warned_at' => null,
            ])->save();

            return $draft;
        });

        Log::info('expenses.draft_updated', ['draft_id' => $draft->id, 'exceeds_policy' => $draft->exceeds_policy]);

        return $draft;
    }

    private function check(ExpenseDraft $draft, DraftChanges $changes, int $amount): void
    {
        if ($amount <= 0) {
            throw new RequestRefused('amount_not_positive');
        }

        if ($draft->cfdi_total_cents !== null && $amount > $draft->cfdi_total_cents) {
            throw new RequestRefused('invoice_short');
        }

        // Only a category it is moved to must be in use: one archived since it was kept stays while other things change.
        if ($changes->categoryId !== null && ! ExpenseCategory::query()->whereKey($changes->categoryId)->whereNull('archived_at')->exists()) {
            throw new RequestRefused('category_unavailable');
        }

        if ($changes->spentOn !== null && $changes->spentOn->toDateString() > CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString()) {
            throw new RequestRefused('spent_on_future');
        }
    }

    /** What the person wrote, trimmed, when they wrote something (blank takes it off); otherwise what it had. */
    private static function written(?string $given, ?string $had): ?string
    {
        $written = $given === null ? $had : trim($given);

        return $written === '' ? null : $written;
    }
}

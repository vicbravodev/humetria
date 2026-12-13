<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Support\CenterAccess;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\ReceiptFiles;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The person drops an expense they kept to ask for later (plan «Por enviar», §3). It goes with its receipt, whose files go
 * once it is gone and whose room is given back; its invoice or ticket is free to be used again. Frozen while the person's
 * work center has Gastos off: nothing of it is dropped then.
 */
final readonly class DeleteDraft
{
    public function __construct(private CenterAccess $access, private ReceiptFiles $files) {}

    /**
     * @throws ModelNotFoundException<ExpenseDraft> when the expense is not one this person keeps
     * @throws RequestRefused center_disabled
     */
    public function handle(string $draftId, string $employeeId): void
    {
        $draft = DB::transaction(function () use ($draftId, $employeeId): ExpenseDraft {
            PersonLock::of($employeeId);
            $draft = ExpenseDraft::query()->where('employee_id', $employeeId)->findOrFail($draftId);

            if (! $this->access->enabledFor($employeeId)) {
                throw new RequestRefused('center_disabled');
            }

            $draft->delete();

            return $draft;
        });

        $this->files->discard(...array_values(array_filter([$draft->xml_path, $draft->pdf_path, $draft->photo_path])));

        Log::info('expenses.draft_deleted', ['draft_id' => $draft->id]);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Leave\Actions;

use App\Actions\RecordAudit;
use App\Models\AuditEntry;
use App\Modules\Leave\Models\LeaveStatement;
use Illuminate\Support\Facades\Log;

/** That an annual statement was printed, by RH or by the person in their portal (no user then): the record gives its folio. */
final readonly class RecordStatementPrint
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(LeaveStatement $statement): AuditEntry
    {
        $entry = $this->audit->handle('leave.statement_printed', $statement);
        Log::info('leave.statement_printed', ['statement_id' => $statement->id]);

        return $entry;
    }
}

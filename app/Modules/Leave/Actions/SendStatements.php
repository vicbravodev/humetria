<?php

declare(strict_types=1);

namespace App\Modules\Leave\Actions;

use App\Modules\Leave\Data\StatementSendOutcome;
use App\Modules\Leave\Jobs\SendStatementReady;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use Illuminate\Support\Facades\Log;

/**
 * What RH sends people of the current company about their annual statement (criterio C-10): whoever has a key of their own is
 * told that their oldest unconfirmed one is ready, with no access link; whoever has none is invited to their portal
 * (InviteToPortal); whoever has a key and nothing to confirm gets nothing. Who left or is of another company is left out.
 */
final readonly class SendStatements
{
    public function __construct(
        private Roster $roster,
        private WorkerCredentials $credentials,
        private PortalNotices $notices,
        private InviteToPortal $invite,
        private CurrentTenant $tenant,
    ) {}

    /**
     * @param  list<string>  $employeeIds
     * @param  int  $userId  who of RH asked for it
     */
    public function handle(array $employeeIds, int $userId): StatementSendOutcome
    {
        $people = array_filter($this->roster->findMany($employeeIds), fn (RosterEntry $person): bool => $person->active);
        $keys = $this->credentials->countsByEmployee($employeeIds);
        // Newest first, so the oldest of each person is the one that stays.
        $pending = LeaveStatement::query()->whereIn('employee_id', $employeeIds)->whereNull('acknowledged_at')->orderByDesc('issued_at')->get(['id', 'employee_id'])
            ->mapWithKeys(fn (LeaveStatement $statement): array => [$statement->employee_id => $statement->id]);
        $notified = $covered = $unreached = 0;
        $withoutKey = [];

        foreach ($people as $person) {
            if (($keys[$person->id]->active ?? 0) === 0) {
                $withoutKey[] = $person->id;

                continue;
            }

            $statementId = $pending->get($person->id);

            if ($statementId === null) {
                $covered++;
            } elseif ($person->email !== null || $this->notices->reachesByWhatsApp($person->id, $person->mobile, SendStatementReady::TEMPLATE)) {
                SendStatementReady::dispatch($this->tenant->id(), $statementId);
                $notified++;
            } else {
                $unreached++;
            }
        }

        $invited = $withoutKey === [] ? 0 : $this->invite->handle($withoutKey, $userId);
        $outcome = new StatementSendOutcome($notified, $invited, $covered, $unreached + count($withoutKey) - $invited);

        Log::info('leave.statements_sent', [...get_object_vars($outcome), 'user_id' => $userId]);

        return $outcome;
    }
}

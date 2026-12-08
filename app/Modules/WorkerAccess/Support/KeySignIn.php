<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerSignIn;
use App\Modules\WorkerAccess\Data\SignedBy;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Enums\EntryVia;
use App\Modules\WorkerAccess\Events\WorkerSessionClosed;
use App\Modules\WorkerAccess\Models\WorkerAccessState;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * A verified signature opens the person's session (WorkerSessionStore, which also leaves the remembered person on every start by
 * key) and the phone remembers them (KnownPerson). Logs carry ids only.
 */
final readonly class KeySignIn implements WorkerSignIn
{
    public function __construct(private WorkerSessionStore $store, private RequestWorkerSession $session, private Companies $companies, private PortalPeople $people) {}

    public function open(SignedBy $signed): void
    {
        $session = $this->session->session();

        if ($session?->via === EntryVia::Key && $session->identity->employeeId === $signed->employeeId) {
            $this->store->prove();

            return;
        }

        $this->store->start($signed->employeeId, EntryVia::Key, $signed->credentialId);
        Log::info('worker_access.entered', ['employee_id' => $signed->employeeId, 'via' => EntryVia::Key->value, 'key_id' => $signed->credentialId]);
    }

    public function close(): void
    {
        $person = $this->session->current();
        $this->store->end();
        KnownPerson::forget($this->companies->current()->slug);
        // What other modules keep of the person in this session goes too (Attendance: who marked or read their week here).
        event(new WorkerSessionClosed);

        if ($person !== null) {
            Log::info('worker_access.left', ['employee_id' => $person->employeeId]);
        }
    }

    public function remembered(): ?string
    {
        $known = KnownPerson::read();
        $company = $this->companies->current();

        if ($known === null || $known->tenantId !== $company->id || $company->blocked) {
            return null;
        }

        $keyInUse = WorkerCredential::query()->whereKey($known->credentialId)->where('employee_id', $known->employeeId)->whereNull('revoked_at')->exists();
        $validAfter = WorkerAccessState::query()->where('employee_id', $known->employeeId)->value('valid_after');
        $person = $keyInUse ? $this->people->find($known->employeeId) : null;

        return $person !== null && $person->active && ! ($validAfter instanceof CarbonImmutable && $known->issuedAt->lte($validAfter)) ? $person->id : null;
    }

    public function withKey(): ?WorkerIdentity
    {
        $session = $this->session->session();

        return $session?->via === EntryVia::Key ? $session->identity : null;
    }
}

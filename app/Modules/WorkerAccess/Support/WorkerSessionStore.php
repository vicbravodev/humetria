<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Enums\EntryVia;
use App\Modules\WorkerAccess\Models\WorkerAccessState;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * The person's session, kept as the `worker` entry of Laravel's session (decision 4 of the spec): the only class that reads or
 * writes it. It holds only while all of this does: it is of the company of the request, it was used in the last 30 minutes
 * and opened in the last 8 hours (config/worker_access.php), it opened after the person's `valid_after`, the person is still
 * active, the company is not blocked and, for one by key, that key is not revoked. Its last recent proof (`proof_at`) is set by entering with a key and by prove(). Otherwise the entry is forgotten and the request goes on as a visitor's. Every
 * request it holds for moves its last use on. Entering and leaving change the session id and destroy the old one; leaving forgets only this entry. Every start by key
 * leaves the remembered person (KnownPerson).
 */
final readonly class WorkerSessionStore implements WorkerSession
{
    private const string KEY = 'worker';

    public function __construct(private Companies $companies, private PortalPeople $people) {}

    public function current(): ?WorkerIdentity
    {
        return $this->open()?->identity;
    }

    public function open(): ?OpenSession
    {
        $entry = session()->get(self::KEY);

        if (! is_array($entry)) {
            return null;
        }

        $session = $this->holding($entry);

        if ($session === null) {
            session()->forget(self::KEY);
            // Ended by itself (without use, by its hours, or the person left the company): «Atrás» asks the server again too.
            Inertia::clearHistory();

            return null;
        }

        session()->put(self::KEY.'.seen_at', self::stamp(CarbonImmutable::now()));

        return $session;
    }

    /** Opens the session of a person of the current company, with a new session id. */
    public function start(string $employeeId, EntryVia $via, ?string $credentialId = null): void
    {
        $now = self::stamp(CarbonImmutable::now());

        // The old id is destroyed: it keeps nothing of whoever was in before, nor does the history of this browser (Inertia).
        session()->regenerate(true);
        Inertia::clearHistory();
        request()->attributes->remove(RequestWorkerSession::ATTRIBUTE);
        session()->put(self::KEY, [
            'tenant_id' => $this->companies->current()->id,
            'employee_id' => $employeeId,
            'entered_at' => $now,
            'seen_at' => $now,
            'via' => $via->value,
            'credential_id' => $credentialId,
            // A key's signature is a recent proof; a link is not.
            'proof_at' => $via === EntryVia::Key ? $now : null,
        ]);

        // A session by key leaves the phone remembering the person for 30 days; a link never does.
        if ($via === EntryVia::Key && $credentialId !== null) {
            $company = $this->companies->current();
            (new KnownPerson($company->id, $employeeId, $credentialId, CarbonImmutable::now()))->remember($company->slug);
        }
    }

    /** The person of the session just proved it is them (their key signed, or their code was right): a recent proof from now. */
    public function prove(): void
    {
        session()->put(self::KEY.'.proof_at', self::stamp(CarbonImmutable::now()));
        request()->attributes->remove(RequestWorkerSession::ATTRIBUTE);
    }

    /** Leaves: forgets only the person's entry, with a new session id; the old id is destroyed, so it holds nothing of them. */
    public function end(): void
    {
        session()->forget(self::KEY);
        session()->regenerate(true);
        // «Atrás» asks the server again instead of showing the person's pages to whoever uses the phone next.
        Inertia::clearHistory();
        request()->attributes->remove(RequestWorkerSession::ATTRIBUTE);
    }

    /**
     * @param  array<mixed>  $entry
     */
    private function holding(array $entry): ?OpenSession
    {
        $company = $this->companies->current();
        $employeeId = $entry['employee_id'] ?? null;
        $via = EntryVia::tryFrom(is_string($entry['via'] ?? null) ? $entry['via'] : '');
        $enteredAt = self::time($entry['entered_at'] ?? null);
        $seenAt = self::time($entry['seen_at'] ?? null);
        $now = CarbonImmutable::now();

        if (($entry['tenant_id'] ?? null) !== $company->id || $company->blocked || ! is_string($employeeId) || $via === null || $enteredAt === null || $seenAt === null
            || $seenAt->addMinutes(config()->integer('worker_access.session.idle_minutes'))->lt($now)
            || $enteredAt->addHours(config()->integer('worker_access.session.absolute_hours'))->lt($now)) {
            return null;
        }

        $validAfter = WorkerAccessState::query()->where('employee_id', $employeeId)->value('valid_after');
        $person = $this->people->find($employeeId);

        if (($validAfter instanceof CarbonImmutable && $enteredAt->lte($validAfter)) || $person === null || ! $person->active) {
            return null;
        }

        $credentialId = $entry['credential_id'] ?? null;

        // A session by key holds while that key is in use, as the name it leaves does (KeySignIn::remembered()); only a uuid names a key.
        if ($via === EntryVia::Key && is_string($credentialId) && Str::isUuid($credentialId)
            && WorkerCredential::query()->whereKey($credentialId)->whereNotNull('revoked_at')->exists()) {
            return null;
        }

        return new OpenSession(new WorkerIdentity($company->id, $person->id, $company->tradeName, $person->name), $via, is_string($credentialId) ? $credentialId : null, self::time($entry['proof_at'] ?? null));
    }

    private static function stamp(CarbonImmutable $time): string
    {
        return $time->format('Y-m-d\TH:i:s.uP');
    }

    private static function time(mixed $value): ?CarbonImmutable
    {
        return is_string($value) ? CarbonImmutable::parse($value) : null;
    }
}

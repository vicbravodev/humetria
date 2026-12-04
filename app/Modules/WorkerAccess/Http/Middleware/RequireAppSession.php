<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Middleware;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Enums\KeyKind;
use App\Modules\WorkerAccess\Exceptions\WorkerApiError;
use App\Modules\WorkerAccess\Models\WorkerAccessState;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSession;
use App\Modules\WorkerAccess\Support\PortalPeople;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * The session of the app (contract §3), after ResolveWorkerTenant. It holds while all of this does, as every person's session
 * (WorkerSessionStore): used in the last 30 minutes, opened in the last 8 hours and after the person's `valid_after`, its phone
 * not revoked and the person still active. One that stopped holding is deleted (401); one that holds in another company is not
 * there (404). The person is never the user of the request.
 */
final readonly class RequireAppSession
{
    public function __construct(private Companies $companies, private PortalPeople $people) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->token($request) ?? $this->expired();
        $now = CarbonImmutable::now();
        $openedAt = $this->time($token->getAttribute('created_at'));
        $usedAt = $this->time($token->getAttribute('last_used_at')) ?? $openedAt;
        $expiresAt = $this->time($token->getAttribute('expires_at'));

        if ($openedAt === null || $usedAt === null || $expiresAt === null || $expiresAt->lt($now)
            || $usedAt->addMinutes(config()->integer('worker_access.session.idle_minutes'))->lt($now)) {
            $this->expired($token);
        }

        // Read inside the company of the address: a phone of another company is not found.
        $key = WorkerCredential::query()->where('kind', KeyKind::Device)->whereKey($token->getAttribute('tokenable_id'))->first();
        abort_if($key === null, 404);

        $validAfter = WorkerAccessState::query()->where('employee_id', $key->employee_id)->value('valid_after');
        $person = $this->people->find($key->employee_id);

        if ($key->revoked_at !== null || ($validAfter instanceof CarbonImmutable && $openedAt->lte($validAfter)) || $person === null || ! $person->active) {
            $this->expired($token);
        }

        $token->forceFill(['last_used_at' => $now])->save();
        $company = $this->companies->current();
        (new AppSession(new WorkerIdentity($company->id, $person->id, $company->tradeName, $person->name), $key->id, $openedAt))->remember($request);

        return $next($request);
    }

    /** The token of the header; only the shape Sanctum gives, so nothing else reaches the database. */
    private function token(Request $request): ?PersonalAccessToken
    {
        $bearer = (string) $request->bearerToken();

        return preg_match('/^\d{1,18}\|[A-Za-z0-9]+$/', $bearer) === 1 ? PersonalAccessToken::findToken($bearer) : null;
    }

    private function expired(?PersonalAccessToken $token = null): never
    {
        $token?->delete();

        throw new WorkerApiError('session_expired', 401);
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        return $value instanceof DateTimeInterface ? CarbonImmutable::instance($value) : null;
    }
}

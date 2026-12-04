<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\WorkerAccess\Data\WorkerIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use LogicException;

/** The session of the app that holds in this request (RequireAppSession leaves it): who, with which phone, and its proof. */
final readonly class AppSession
{
    private const string ATTRIBUTE = 'worker.app_session';

    public function __construct(public WorkerIdentity $identity, public string $keyId, public CarbonImmutable $provedAt) {}

    public function remember(Request $request): void
    {
        $request->attributes->set(self::ATTRIBUTE, $this);
    }

    /** @throws LogicException on a route without RequireAppSession */
    public static function of(Request $request): self
    {
        $session = $request->attributes->get(self::ATTRIBUTE);

        return $session instanceof self ? $session : throw new LogicException('This route takes no session of the app.');
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Kiosk;

use App\Modules\Surveys\Models\Application;
use Illuminate\Http\Request;

/**
 * What a tablet in modo tableta holds: the company and the application it answers, in an httpOnly cookie that EncryptCookies
 * seals, so nobody writes their own. It holds no expiry: every request asks the application whether it still takes answers
 * (AnswerGate), so extending the close keeps the tablet working and closing it stops it, without touching the tablet.
 */
final readonly class KioskPass
{
    public const string COOKIE = 'survey_kiosk';

    public function __construct(public string $tenantId, public string $applicationId) {}

    /** The pass the request carries, or null for none or one that does not read as a pass. */
    public static function from(Request $request): ?self
    {
        $cookie = $request->cookie(self::COOKIE);
        $pass = is_string($cookie) ? json_decode($cookie, true) : null;

        return is_array($pass) && is_string($pass['tenant_id'] ?? null) && is_string($pass['application_id'] ?? null)
            ? new self($pass['tenant_id'], $pass['application_id'])
            : null;
    }

    /** Whether it is the pass of this application, of this company: any other leads nowhere. */
    public function allows(Application $application): bool
    {
        return $this->tenantId === $application->tenant_id && $this->applicationId === $application->id;
    }

    public function value(): string
    {
        return json_encode(['tenant_id' => $this->tenantId, 'application_id' => $this->applicationId], JSON_THROW_ON_ERROR);
    }
}

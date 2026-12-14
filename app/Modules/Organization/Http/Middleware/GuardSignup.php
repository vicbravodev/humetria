<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Middleware;

use App\Modules\Organization\Support\OpenedSignupLink;
use App\Modules\Organization\Support\PublicSignupLinks;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * What stands before a signup request is read: the link of the token, as its page answers it (unknown, 404; paused, 409;
 * closed or expired, 410), and a hidden field a person never fills. A bot that filled it gets the same answer as a real
 * request, and nothing is kept.
 */
final readonly class GuardSignup
{
    public const string HONEYPOT = 'website';

    public const string ATTRIBUTE = 'signup_link';

    /** What every request gets back, of someone new or already registered, and the bot too. */
    public const array RECEIVED = ['received' => true]; // @pest-mutate-ignore: RemoveArrayItem,TrueToFalse

    public function __construct(private PublicSignupLinks $links) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->route('token');
        $opened = is_string($token) ? $this->links->open($token) : null;

        if ($opened === null) {
            return new JsonResponse(['message' => 'Este enlace ya no está disponible.'], 404);
        }

        if ($opened->state() === 'paused') {
            return new JsonResponse(['message' => 'Este enlace está pausado por ahora.'], 409);
        }

        if ($opened->state() === 'closed') {
            return new JsonResponse(['message' => 'Este enlace ya no recibe solicitudes.'], 410);
        }

        if ($request->filled(self::HONEYPOT)) {
            Log::info('signup_request.spam_blocked', ['signup_link_id' => $opened->link->id]);

            return new JsonResponse(self::RECEIVED, 201);
        }

        $request->attributes->set(self::ATTRIBUTE, $opened);

        return $next($request);
    }

    public static function opened(Request $request): OpenedSignupLink
    {
        $opened = $request->attributes->get(self::ATTRIBUTE);

        abort_unless($opened instanceof OpenedSignupLink, 404);

        return $opened;
    }
}

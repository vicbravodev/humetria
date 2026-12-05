<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The superadmin works as the owner, not as their login: while impersonating, the owner's own account
 * (profile, password, two-factor, passkeys) answers 404, as if it were not there. Fortify registers
 * its routes itself, so this guards them by name instead of per route.
 */
final class ForbidWhileImpersonating
{
    public function __construct(private readonly Impersonation $impersonation) {}

    /**
     * Names of the owner's account routes, and of the routes that open a complaint: not even a superadmin acting as the owner
     * reads a case (criterio C-44). Every route under admin/user/ must be here: a test enumerates them. A name may end in *.
     *
     * @return list<string>
     */
    public static function protectedRoutes(): array
    {
        return [
            'profile.edit', 'profile.update', 'profile.destroy',
            'security.edit', 'user-password.update',
            'password.confirm', 'password.confirm.store', 'password.confirmation',
            'two-factor.confirm', 'two-factor.enable', 'two-factor.disable', 'two-factor.qr-code',
            'two-factor.recovery-codes', 'two-factor.regenerate-recovery-codes', 'two-factor.secret-key',
            'passkey.store', 'passkey.registration-options', 'passkey.destroy',
            'tenant.complaints.index', 'tenant.complaints.cases.*', 'tenant.complaints.procedure',
            // What is paid and by whom is the staff's, never the owner's: nothing of billing is reached while acting as one.
            'billing.*',
            // The platform's own tools (audit trail, users, demos): the owner's role never reaches them.
            'audit.*', 'platform-users.*', 'overview.*', 'operations.*',
            // The owner's own preferences about the guided tour: whoever works as them changes none of it.
            'tenant.first-steps.*',
            // How a company's people sign in is the owner's alone: whoever works as them never changes it.
            'tenant.sso.*',
            // Roles and permissions are the owner's alone: whoever works as them reads them, and changes none.
            'tenant.roles.create', 'tenant.roles.store', 'tenant.roles.update', 'tenant.roles.destroy', 'tenant.members.permissions.update',
            // Accepting the words that let the company write to its people through WhatsApp is the owner's: nobody works as them for it.
            'tenant.channels.update',
            // Which notices go by WhatsApp, and so what the company pays: the owner's too, like the channels on the same page.
            'tenant.channels.notices.update',
            // How a person of the staff hears of a new conversation message, and the phone it goes to: theirs alone.
            'conversations.notices',
            // A signature is the account's own act with its key: whoever works as the owner never signs, nor prints an acta as them.
            'tenant.signatures.*',
        ];
    }

    /** Whether a route is one of those guarded by name. */
    public static function guards(string $routeName): bool
    {
        return Str::is(self::protectedRoutes(), $routeName);
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($this->impersonation->isActive() && $request->routeIs(...self::protectedRoutes()), 404);

        return $next($request);
    }
}

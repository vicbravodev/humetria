<?php

declare(strict_types=1);

namespace App\Modules\Sso\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sso\Actions\CompleteSsoSignIn;
use App\Modules\Sso\Actions\FindSsoCompany;
use App\Modules\Sso\Actions\OpenSsoSignIn;
use App\Modules\Sso\Exceptions\SsoSignInFailed;
use App\Modules\Sso\Support\OidcProviders;
use App\Modules\Tenancy\Contracts\CompanyRegistry;
use App\Support\CompanySignIn;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sign-in with a company's own identity provider, for people who already have an account in it. Guests reach it, so every
 * refusal is the same page with the same words: nothing says whether a company or a person exists.
 */
final class SsoSignInController extends Controller
{
    private const string GENERIC = 'No pudimos iniciar tu sesión con SSO. Si el problema sigue, pide ayuda a quien administra tu cuenta.';

    public function discover(Request $request, FindSsoCompany $find, OidcProviders $providers, CompanyRegistry $companies): RedirectResponse|Response
    {
        $email = $request->string('email')->toString();

        if ($providers->isStaffEmail($email)) {
            return Inertia::location(route('sso.staff.start'));
        }

        $slug = $find->handle($email);

        return $slug === null ? $this->refused('unknown_domain', null, $request, $companies) : Inertia::location(route('sso.start', $slug));
    }

    public function start(Request $request, #[RouteParameter('tenant')] string $company, CompanyRegistry $companies, OpenSsoSignIn $open, OidcProviders $providers): RedirectResponse
    {
        $brief = $companies->findBySlug($company);
        $connection = $brief === null ? null : $open->handle($brief->id);
        abort_if($brief === null || $connection === null, 404);

        $nonce = Str::random(40);

        try {
            $redirect = $providers->for($connection, $request, $nonce)->redirect();
        } catch (SsoSignInFailed $failed) {
            return $this->refused($failed->reason, $brief->id, $request, $companies);
        }

        $request->session()->put(['sso.tenant_id' => $brief->id, 'sso.nonce' => $nonce]);

        return $redirect;
    }

    public function callback(Request $request, OpenSsoSignIn $open, OidcProviders $providers, CompleteSsoSignIn $complete, CompanyRegistry $companies): RedirectResponse
    {
        $tenantId = $request->session()->pull('sso.tenant_id');
        $nonce = $request->session()->pull('sso.nonce');

        if (! is_string($tenantId) || ! is_string($nonce)) {
            return $this->refused('no_sign_in_started', null, $request, $companies);
        }

        $connection = $open->handle($tenantId);

        if ($connection === null) {
            return $this->refused('not_available', $tenantId, $request, $companies);
        }

        try {
            $user = $complete->handle($tenantId, $providers->for($connection, $request, $nonce)->identity());
        } catch (SsoSignInFailed $failed) {
            return $this->refused($failed->reason, $tenantId, $request, $companies);
        } catch (InvalidStateException) {
            return $this->refused('invalid_state', $tenantId, $request, $companies);
        }

        // A session the person had already opened with their password (and second factor) stays as wide as it was.
        $alreadyIn = Auth::id() === $user->id;
        Auth::login($user);
        $request->session()->regenerate();
        $this->remember($request, $user->id, $tenantId, $alreadyIn);

        return redirect()->intended(route('tenant.dashboard', $companies->find($tenantId)->slug ?? ''));
    }

    /**
     * Marks the company in this session, for this person only: what another person's sign-in left is dropped. A session the
     * provider opened is confined to the companies whose providers vouched for the person (RequireSsoWhenEnforced): a provider
     * speaks for its own company, never for the rest of the account.
     */
    private function remember(Request $request, int $userId, string $tenantId, bool $alreadyIn): void
    {
        $same = $request->session()->get('sso.user_id') === $userId;
        $kept = $same ? $request->session()->get('sso.tenants') : [];
        $tenants = is_array($kept) ? array_values(array_filter($kept, is_string(...))) : [];
        $confined = ! $alreadyIn || ($same && $request->session()->get('sso.confined') === true);

        $request->session()->put(['sso.user_id' => $userId, 'sso.tenants' => array_values(array_unique([...$tenants, $tenantId])), 'sso.confined' => $confined]);
    }

    /** Back to the sign-in it started from: the company's own when it was this company's (M4), the general one otherwise. */
    private function refused(string $reason, ?string $tenantId, Request $request, CompanyRegistry $companies): RedirectResponse
    {
        Log::info('sso.sign_in_failed', ['tenant_id' => $tenantId, 'reason' => $reason]);

        $slug = CompanySignIn::slug($request->session());
        $own = $slug !== null && $tenantId !== null && $companies->find($tenantId)?->slug === $slug;

        return ($own ? to_route('company.login', $slug) : to_route('login'))->withErrors(['sso' => self::GENERIC]);
    }
}

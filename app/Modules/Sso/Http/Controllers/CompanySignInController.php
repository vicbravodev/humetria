<?php

declare(strict_types=1);

namespace App\Modules\Sso\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sso\Actions\OpenSsoSignIn;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CompanyRegistry;
use App\Support\CompanySignIn;
use App\Support\CompanySignInLink;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

/**
 * The sign-in of one company (M4, marca compartida): its logo, accent and name around Fortify's own form, which posts to the
 * general login.store, so passwords, passkeys, 2FA, throttles and their answers are the general sign-in's and say nothing of
 * who belongs to the company. Whoever signs in through it lands in the company, or on the page of it that an email linked. A company that does not exist, or that a
 * person suspended or archived, is the same 404.
 */
final class CompanySignInController extends Controller
{
    public function __invoke(Request $request, #[RouteParameter('tenant')] string $slug, CompanyRegistry $registry, Companies $companies, OpenSsoSignIn $sso): RedirectResponse|Response
    {
        $brief = $registry->findBySlug($slug);
        abort_if($brief === null || $brief->withdrawn, 404);

        // The page of the company an email linked (CompanySignInLink); anything else is not followed.
        $to = $request->query('to');
        $page = is_string($to) && CompanySignInLink::within($to, $brief->slug) ? url($to) : null;

        if ($request->user() !== null) {
            return redirect()->to($page ?? route('tenant.dashboard', $brief->slug));
        }

        // What an earlier company's sign-in set is not where the person was going: this company's sign-in replaces it.
        CompanySignIn::leave($request->session());

        // Where the person was already going (an invitation, a page of the panel) wins over the company, not over the link.
        $intended = $page !== null || ! $request->session()->has('url.intended') ? $page ?? route('tenant.dashboard', $brief->slug) : null;

        if ($intended !== null) {
            redirect()->setIntendedUrl($intended);
        }

        CompanySignIn::start($request->session(), $brief->slug, $intended);

        // Its brand reaches the page as it does inside the company (the shared `brand`).
        $companies->enter($brief->id);

        return Inertia::render('sso/company-login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'sso' => $sso->handle($brief->id) === null ? null : route('sso.start', $brief->slug),
        ]);
    }
}

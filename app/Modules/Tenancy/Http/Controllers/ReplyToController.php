<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\ConfirmReplyTo;
use App\Modules\Tenancy\Actions\SendReplyToConfirmation;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The link sent to the address a company wants its people's replies at: it shows which company asked and confirms only on
 * a click (a mail scanner that follows links confirms nothing). Signed (the route's middleware) and bound to the address:
 * once it changed, the link answers 404.
 */
final class ReplyToController extends Controller
{
    public function show(Request $request, string $tenant): Response
    {
        $company = $this->companyOf($request, $tenant);

        return Inertia::render('tenancy/reply-to-confirm', [
            'company' => $company->trade_name,
            'address' => $company->reply_to ?? '',
            'confirmed' => $company->reply_to_confirmed_at !== null,
            'confirmUrl' => URL::temporarySignedRoute('reply-to.confirm', now()->addHour(), ['tenant' => $company->id, 'for' => $request->query('for')]),
        ]);
    }

    public function confirm(Request $request, string $tenant, ConfirmReplyTo $confirmReplyTo): RedirectResponse
    {
        $company = $this->companyOf($request, $tenant);

        $confirmReplyTo->handle($company);

        return redirect()->to(URL::temporarySignedRoute('reply-to.show', now()->addHour(), ['tenant' => $company->id, 'for' => $request->query('for')]));
    }

    /** The company of the link, while the address it was sent to is still the one it waits for. */
    private function companyOf(Request $request, string $id): Tenant
    {
        $company = Tenant::query()->find($id);
        $for = $request->query('for');

        abort_if($company === null || $company->reply_to === null || ! is_string($for) || ! hash_equals(SendReplyToConfirmation::fingerprint($company->reply_to), $for), 404);

        return $company;
    }
}

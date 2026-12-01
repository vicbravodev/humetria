<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenancy\Actions\AcceptInvitation;
use App\Modules\Tenancy\Data\CompanyRoleSummary;
use App\Modules\Tenancy\Enums\InvitationStatus;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Exceptions\InvitationNoLongerValid;
use App\Modules\Tenancy\Http\Requests\AcceptInvitationRequest;
use App\Modules\Tenancy\Models\TenantInvitation;
use App\Modules\Tenancy\Support\CompanyRoles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page reached from the invitation email. The token in the URL is the only credential, except for an email that
 * already has an account: that account must be the one signed in, so the link can never take it over.
 */
final class AcceptInvitationController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $invitation = $this->pendingInvitation($token);
        $state = $invitation === null ? 'invalid' : $this->stateFor($invitation, $request->user());
        $role = $invitation?->role === null ? null : CompanyRoles::summary($invitation->role->name, $invitation->role->getAttribute('label'));

        if ($state === 'sign_in') {
            // Fortify's login sends the account back here once it signs in.
            redirect()->setIntendedUrl(route('invitations.show', $token));
        }

        return Inertia::render('tenancy/accept-invitation', [
            'state' => $state,
            'trade_name' => $invitation?->tenant?->trade_name,
            // Its own sign-in (M4), where an existing account signs in to join.
            'slug' => $invitation?->tenant?->slug,
            'invited_as' => $invitation?->tenant === null || $role === null ? null : $this->invitedAs($role, $invitation->tenant->trade_name),
            'inviter' => $invitation?->inviter?->name,
            'role' => $role?->key,
            'role_label' => $role?->label,
            'union' => $invitation?->tenant?->isUnion() ?? false,
            'email' => $invitation?->email,
            'name' => $invitation?->name,
            'token' => $token,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function accept(AcceptInvitationRequest $request, string $token, AcceptInvitation $acceptInvitation): RedirectResponse
    {
        $invitation = $this->pendingInvitation($token);

        if ($invitation === null) {
            return redirect()->route('invitations.show', $token);
        }

        $user = $request->user();
        $state = $this->stateFor($invitation, $user);

        // Never accepts for another account, nor replaces its session with the invited one.
        abort_if($state === 'other_account', 403);

        // An existing account joins after signing in; a new password must never replace its own. The link asks it to
        // sign in and brings it back afterwards.
        if ($state === 'sign_in') {
            return redirect()->route('invitations.show', $token);
        }

        try {
            $user = $acceptInvitation->handle($invitation, $user ?? $request->toData());
        } catch (InvitationNoLongerValid) {
            return redirect()->route('invitations.show', $token);
        }

        Auth::login($user);
        $request->session()->regenerate();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Te damos la bienvenida a {$invitation->tenant?->trade_name}."]);

        return redirect()->route('dashboard');
    }

    /** Signs out whoever is signed in and comes back to the link, where the invited account can sign in. */
    public function switchAccount(Request $request, string $token): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        // Someone else signs in next on this browser: «Atrás» must not decrypt the panel of whoever was here.
        Inertia::clearHistory();

        return redirect()->route('invitations.show', $token);
    }

    /**
     * @return 'confirm'|'other_account'|'sign_in'|'new_account'
     */
    private function stateFor(TenantInvitation $invitation, ?User $user): string
    {
        if ($user !== null) {
            return $user->hasVerifiedEmail() && Str::lower($user->email) === $invitation->email ? 'confirm' : 'other_account';
        }

        // An address nobody proved holds no account: the link, sent to it, is the proof.
        return User::query()->whereRaw('lower(email) = ?', [$invitation->email])->whereNotNull('email_verified_at')->exists() ? 'sign_in' : 'new_account';
    }

    /** How the link page says what the person joins as: a template in its own words, a role of the company's by its label. */
    private function invitedAs(CompanyRoleSummary $role, string $tradeName): string
    {
        return TenantRole::tryFrom($role->key)?->invitedAs($tradeName) ?? "Te invitaron como {$role->label} de {$tradeName}";
    }

    private function pendingInvitation(string $token): ?TenantInvitation
    {
        $invitation = TenantInvitation::query()
            ->with(['tenant', 'inviter:id,name', 'role'])
            ->where('token_hash', TenantInvitation::hashToken($token))
            ->first();

        return $invitation?->status() === InvitationStatus::Pending ? $invitation : null;
    }
}

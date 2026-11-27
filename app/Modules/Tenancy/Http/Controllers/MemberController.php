<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Impersonation;
use App\Models\User;
use App\Modules\Tenancy\Actions\CancelInvitation;
use App\Modules\Tenancy\Actions\ChangeMemberRole;
use App\Modules\Tenancy\Actions\GrantMemberPermissions;
use App\Modules\Tenancy\Actions\InviteMember;
use App\Modules\Tenancy\Actions\RemoveMember;
use App\Modules\Tenancy\Actions\ResendInvitation;
use App\Modules\Tenancy\Data\CompanyRoleSummary;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Exceptions\InvitationNoLongerValid;
use App\Modules\Tenancy\Http\Requests\ChangeMemberRoleRequest;
use App\Modules\Tenancy\Http\Requests\InviteMemberRequest;
use App\Modules\Tenancy\Http\Requests\UpdateMemberPermissionsRequest;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantInvitation;
use App\Modules\Tenancy\Models\TenantMembership;
use App\Modules\Tenancy\Support\CompanyRoles;
use App\Modules\Tenancy\Support\DisplayDate;
use App\Modules\Tenancy\Support\PermissionGroups;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;
use Spatie\Permission\Models\Role;

/**
 * «Usuarios»: who has access to the company and with which role. Only its owner manages it; the owner's own
 * membership is never changed here (that is the superadmin's console), so nobody removes themself.
 */
final class MemberController extends Controller
{
    private const int PER_PAGE = 25;

    public function __construct(private readonly CompanyRoles $roles, private readonly Impersonation $impersonation) {}

    public function index(Request $request, Tenant $tenant, #[CurrentUser] User $user): Response
    {
        $this->authorizeOwner();
        $search = $request->string('q')->trim()->limit(100, '')->toString();
        $roles = $this->roles->inCompany($tenant);

        $owner = array_find_key($roles, fn (CompanyRoleSummary $role): bool => $role->key === TenantRole::Owner->value);

        $members = $tenant->memberships()
            ->with('user')
            ->join('users', 'users.id', '=', 'tenant_memberships.user_id')
            ->whereIn('tenant_memberships.user_id', array_keys($roles))
            ->whereHas('user', fn (Builder $person) => $person->matching(['name', 'email'], $search))
            // The owner first, then by name.
            ->orderByRaw('tenant_memberships.user_id = ? desc', [$owner ?? 0])
            ->orderBy('users.name')
            ->orderBy('tenant_memberships.id')
            ->select('tenant_memberships.*')
            ->paginate(self::PER_PAGE, pageName: 'members')
            ->withQueryString();
        $extras = $this->roles->directPermissionCounts($tenant, array_values(array_map(fn (TenantMembership $member): int => $member->user_id, $members->items())));

        return Inertia::render('tenancy/members', [
            // Both lists always come, searched, so each tab says how many it holds; the view only picks the one drawn.
            'filters' => ['q' => $search, 'view' => $request->string('view')->toString() === 'invitations' ? 'invitations' : 'members'],
            'members' => $members->through(fn (TenantMembership $member): array => $this->memberRow($member, $roles[$member->user_id] ?? null, $user, $extras[$member->user_id] ?? 0)),
            'invitations' => $tenant->invitations()->open()->forOwner(false)->matching(['name', 'email'], $search)->with('role')->latest()->orderByDesc('id')
                ->paginate(self::PER_PAGE, pageName: 'invitations')
                ->withQueryString()
                ->through(fn (TenantInvitation $invitation): array => [
                    'id' => $invitation->id,
                    'name' => $invitation->name,
                    'email' => $invitation->email,
                    ...$this->roleOf($invitation),
                    'status' => $invitation->status()->value,
                    'status_label' => $invitation->status()->label(),
                    'expires_on' => DisplayDate::day($invitation->expires_at),
                ]),
            'roles' => $this->assignable($tenant),
        ]);
    }

    /** «Invitar a alguien» (board V3-Roles): the roles the owner can give and what each one can do. */
    public function create(Tenant $tenant): Response
    {
        $this->authorizeOwner();

        return Inertia::render('tenancy/invite-member', [
            'roles' => $this->invitable($tenant),
            // «Permisos adicionales»: what the invitation may bring besides the role.
            'groups' => PermissionGroups::for($tenant, []),
        ]);
    }

    public function invite(InviteMemberRequest $request, Tenant $tenant, InviteMember $inviteMember, #[CurrentUser] User $user): RedirectResponse
    {
        $this->authorizeOwner();
        $inviteMember->handle($tenant, $request->toData(), $user);

        return $this->done($tenant, 'Invitación enviada.', invitations: true);
    }

    public function resend(Tenant $tenant, string $invitation, ResendInvitation $resendInvitation, #[CurrentUser] User $user): RedirectResponse
    {
        $this->authorizeOwner();

        try {
            $resendInvitation->handle($this->invitation($tenant, $invitation), $user);
        } catch (InvitationNoLongerValid) {
            return $this->noLongerOpen($tenant);
        }

        return $this->done($tenant, 'Invitación reenviada.', invitations: true);
    }

    public function cancel(Tenant $tenant, string $invitation, CancelInvitation $cancelInvitation, #[CurrentUser] User $user): RedirectResponse
    {
        $this->authorizeOwner();

        try {
            $cancelInvitation->handle($this->invitation($tenant, $invitation), $user);
        } catch (InvitationNoLongerValid) {
            return $this->noLongerOpen($tenant);
        }

        return $this->done($tenant, 'Invitación cancelada.', invitations: true);
    }

    public function update(ChangeMemberRoleRequest $request, Tenant $tenant, string $member, ChangeMemberRole $changeMemberRole, #[CurrentUser] User $user): RedirectResponse
    {
        $this->authorizeOwner();
        // Validated against the same list: only a role deleted meanwhile is missing.
        $changeMemberRole->handle($this->member($tenant, $member), $this->roles->assignable($tenant, $request->role()) ?? abort(404), $user);

        return $this->done($tenant, 'Rol actualizado.');
    }

    /** «Permisos adicionales»: what the person has besides their role, and where each permission comes from. */
    public function permissions(Tenant $tenant, string $member): Response
    {
        $this->authorizeOwner();
        $membership = $this->member($tenant, $member);
        $person = $membership->user()->sole();
        $effective = $this->roles->effectivePermissions($person, $tenant);

        return Inertia::render('tenancy/member-permissions', [
            'member' => ['id' => $membership->id, 'name' => $person->name, 'email' => $person->email, 'role_label' => $this->roles->of($person, $tenant)?->label],
            'groups' => PermissionGroups::for($tenant, $effective),
            // What is stored for the person themselves, also what their role now gives too (the groups show it as the role's):
            // the page sends it back, so saving never drops it. Only what a save accepts: one the account type no longer admits
            // stays stored (GrantMemberPermissions keeps it) but is not sent, or the form would fail on it every time.
            'direct' => array_values(array_intersect($this->roles->directPermissionsOf($person, $tenant), array_keys($effective), array_keys($this->roles->assignablePermissions($tenant)))),
            'can_manage' => ! $this->impersonation->isActive(),
        ]);
    }

    public function updatePermissions(UpdateMemberPermissionsRequest $request, Tenant $tenant, GrantMemberPermissions $grantMemberPermissions, #[CurrentUser] User $user): RedirectResponse
    {
        $grantMemberPermissions->handle($request->member(), $request->permissions(), $user);

        return $this->done($tenant, 'Permisos actualizados.');
    }

    public function destroy(Tenant $tenant, string $member, RemoveMember $removeMember, #[CurrentUser] User $user): RedirectResponse
    {
        $this->authorizeOwner();
        $removeMember->handle($this->member($tenant, $member), $user);

        return $this->done($tenant, 'Acceso quitado.');
    }

    /**
     * Only people with a role in the company are listed, so both are there; anything else is broken data.
     *
     * @return array{id: int, name: string, email: string, role: string, role_label: string, extra_permissions: int, is_you: bool, since: string}
     */
    private function memberRow(TenantMembership $member, ?CompanyRoleSummary $role, User $you, int $extras): array
    {
        $user = $member->user ?? throw new LogicException("Membership [{$member->id}] has no user.");
        $role ??= throw new LogicException("Membership [{$member->id}] has no role.");

        return [
            'id' => $member->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $role->key,
            'role_label' => $role->label,
            // How many permissions they have besides their role («Permisos adicionales»).
            'extra_permissions' => $extras,
            'is_you' => $user->id === $you->id,
            'since' => DisplayDate::day($member->created_at),
        ];
    }

    /**
     * An open invitation always names its role.
     *
     * @return array{role: string, role_label: string}
     */
    private function roleOf(TenantInvitation $invitation): array
    {
        $role = $invitation->role ?? throw new LogicException("Invitation [{$invitation->id}] has no role.");
        $summary = CompanyRoles::summary($role->name, $role->getAttribute('label'));

        return ['role' => $summary->key, 'role_label' => $summary->label];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function assignable(Tenant $tenant): array
    {
        return array_map(fn (CompanyRoleSummary $role): array => ['value' => $role->key, 'label' => $role->label], $this->roles->assignableSummaries($tenant));
    }

    /**
     * The roles an invitation can give, each with what it switches on: the floor of «Permisos adicionales».
     *
     * @return list<array{value: string, label: string, permissions: list<string>}>
     */
    private function invitable(Tenant $tenant): array
    {
        $held = [];

        foreach (Role::query()->with('permissions')->where(fn (Builder $query) => $query->whereNull('tenant_id')->orWhere('tenant_id', $tenant->id))->get() as $role) {
            $names = [];

            foreach ($role->permissions as $permission) {
                $names[] = $permission->name;
            }

            sort($names);
            $held[$role->name] = $names;
        }

        return array_map(fn (array $role): array => [...$role, 'permissions' => $held[$role['value']] ?? []], $this->assignable($tenant));
    }

    private function authorizeOwner(): void
    {
        Gate::authorize('manage-members');
    }

    /** Another company's person, or the owner, is not found here: the same 404 as one that does not exist. */
    private function member(Tenant $tenant, string $id): TenantMembership
    {
        $member = $tenant->memberships()->findOrFail($id);

        abort_if(($this->roles->inCompany($tenant)[$member->user_id] ?? null)?->key === TenantRole::Owner->value, 404);

        return $member;
    }

    private function invitation(Tenant $tenant, string $id): TenantInvitation
    {
        return $tenant->invitations()->forOwner(false)->findOrFail($id);
    }

    /** Back to «Usuarios»; what touched an invitation comes back to the invitations' tab. */
    private function done(Tenant $tenant, string $message, bool $invitations = false): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->route('tenant.members.index', $invitations ? [$tenant, 'view' => 'invitations'] : $tenant);
    }

    private function noLongerOpen(Tenant $tenant): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => 'Esta invitación ya no está abierta.']);

        return redirect()->route('tenant.members.index', [$tenant, 'view' => 'invitations']);
    }
}

<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Tenancy\Actions\InviteMember;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Http\Controllers\MemberController;
use App\Modules\Tenancy\Http\Requests\InviteMemberRequest;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantInvitation;
use App\Modules\Tenancy\Models\TenantMembership;
use App\Modules\Tenancy\Notifications\InvitationEmail;
use App\Modules\Tenancy\Support\CompanyMembers;
use App\Modules\Tenancy\Support\DisplayDate;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

mutates(MemberController::class, InviteMember::class, InviteMemberRequest::class, CompanyMembers::class, DisplayDate::class);

beforeEach(function (): void {
    $this->travelTo('2026-10-29 18:00 UTC');
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme']);
    $this->owner = User::factory()->create(['name' => 'Olga Owner', 'email' => 'olga@acme.mx']);
    TenantMembership::factory()->for($this->tenant)->for($this->owner)->create();
});

it('lives at /admin/{slug}/members', function (): void {
    expect(route('tenant.members.index', ['tenant' => 'acme'], absolute: false))->toBe('/admin/acme/members')
        ->and(route('tenant.members.invitations.store', ['tenant' => 'acme'], absolute: false))->toBe('/admin/acme/members/invitations');
});

it('lists the people with access, the owner first, and the open invitations', function (): void {
    $hr = User::factory()->create(['name' => 'Beto RH', 'email' => 'beto@acme.mx']);
    TenantMembership::factory()->for($this->tenant)->for($hr)->hr()->create();
    TenantMembership::factory()->for($this->tenant)->for(User::factory()->create(['name' => 'Ana Lectora']))->viewer()->create();
    $invitation = TenantInvitation::factory()->for($this->tenant)->role(TenantRole::Viewer)->create(['name' => 'Carla', 'email' => 'carla@acme.mx']);
    TenantInvitation::factory()->for($this->tenant)->role(TenantRole::Hr)->accepted()->create();
    TenantInvitation::factory()->for($this->tenant)->create(['email' => 'owner-invite@acme.mx']);
    TenantInvitation::factory()->role(TenantRole::Hr)->create(['email' => 'otra@empresa.mx']);

    $this->actingAs($this->owner)
        ->get(route('tenant.members.index', $this->tenant))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tenancy/members')
            ->where('members.data', fn ($members): bool => collect($members)->pluck('name')->all() === ['Olga Owner', 'Ana Lectora', 'Beto RH'])
            ->where('members.data.0.is_you', true)
            ->where('members.data.0.role_label', 'Administra todo')
            ->where('members.data.2', fn ($row): bool => collect($row)->except('id')->all() === [
                'name' => 'Beto RH', 'email' => 'beto@acme.mx', 'role' => 'hr', 'role_label' => 'Ayuda con las rutas', 'extra_permissions' => 0, 'is_you' => false, 'since' => '29 oct 2026',
            ])
            ->where('invitations.total', 1)
            ->where('invitations.data.0', [
                'id' => $invitation->id, 'name' => 'Carla', 'email' => 'carla@acme.mx', 'role' => 'viewer', 'role_label' => 'Solo consulta',
                'status' => 'pending', 'status_label' => 'Invitación enviada', 'expires_on' => '5 nov 2026',
            ])
            ->where('roles', [['value' => 'hr', 'label' => 'Ayuda con las rutas'], ['value' => 'viewer', 'label' => 'Solo consulta'], ['value' => 'committee', 'label' => 'Comisión de seguridad e higiene'], ['value' => 'complaints', 'label' => 'Atención de quejas'], ['value' => 'accounting', 'label' => 'Contabilidad'], ['value' => 'recruiter', 'label' => 'Reclutamiento']]));
});

it('says how many permissions each person has besides their role, here only', function (): void {
    $ana = User::factory()->create(['name' => 'Ana Lectora']);
    $membership = TenantMembership::factory()->for($this->tenant)->for($ana)->viewer()->create();
    TenantMembership::factory()->for($other = Tenant::factory()->create())->for($ana)->viewer()->create();
    app(App\Modules\Tenancy\Actions\GrantMemberPermissions::class)->handle($membership, ['manage-vacations', 'manage-attendance'], $this->owner);
    app(App\Modules\Tenancy\Actions\GrantMemberPermissions::class)->handle(TenantMembership::query()->where('tenant_id', $other->id)->sole(), ['manage-climate'], $this->owner);

    $this->actingAs($this->owner)
        ->get(route('tenant.members.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('members.data.0.extra_permissions', 0)
            ->where('members.data.1.name', 'Ana Lectora')
            ->where('members.data.1.extra_permissions', 2));
});

it('pages the people with access and the invitations, each on its own, the owner always first', function (): void {
    foreach (range(1, 25) as $index) {
        TenantMembership::factory()->for($this->tenant)->for(User::factory()->create(['name' => sprintf('Aaa %02d', $index)]))->viewer()->create();
        TenantInvitation::factory()->for($this->tenant)->role($index % 2 === 0 ? TenantRole::Hr : TenantRole::Viewer)->create(['email' => "persona{$index}@acme.mx"]);
    }

    $this->actingAs($this->owner)
        ->get(route('tenant.members.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('members.total', 26)
            ->where('members.data.0.name', 'Olga Owner')
            ->where('members.data.1.name', 'Aaa 01')
            ->where('invitations.total', 25));

    $this->actingAs($this->owner)
        ->get(route('tenant.members.index', [$this->tenant, 'members' => 2, 'invitations' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.name', 'Aaa 25')
            ->has('invitations.data', 0));
});

it('finds people and open invitations by name or email, without accents and in any order of the words, only in this company', function (): void {
    TenantMembership::factory()->for($this->tenant)->for(User::factory()->create(['name' => 'José Pérez', 'email' => 'jose@acme.mx']))->hr()->create();
    TenantMembership::factory()->for($this->tenant)->for(User::factory()->create(['name' => 'Ana Lectora', 'email' => 'ana@acme.mx']))->viewer()->create();
    TenantMembership::factory()->for($other = Tenant::factory()->create())->for(User::factory()->create(['name' => 'José Ajeno']))->viewer()->create();
    TenantInvitation::factory()->for($this->tenant)->role(TenantRole::Viewer)->create(['name' => 'Josefina Ruiz', 'email' => 'fina@acme.mx']);
    TenantInvitation::factory()->for($this->tenant)->role(TenantRole::Viewer)->create(['name' => 'Carla', 'email' => 'carla@acme.mx']);
    TenantInvitation::factory()->for($this->tenant)->role(TenantRole::Viewer)->cancelled()->create(['name' => 'José Cancelado']);
    TenantInvitation::factory()->for($other)->role(TenantRole::Viewer)->create(['name' => 'José De Otra']);

    $this->actingAs($this->owner)
        ->get(route('tenant.members.index', [$this->tenant, 'q' => ' jose ']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.q', 'jose')
            ->where('members.data', fn ($members): bool => collect($members)->pluck('name')->all() === ['José Pérez'])
            ->where('invitations.data', fn ($invitations): bool => collect($invitations)->pluck('name')->all() === ['Josefina Ruiz']));

    $this->actingAs($this->owner)
        ->get(route('tenant.members.index', [$this->tenant, 'q' => 'perez jose']))
        ->assertInertia(fn (Assert $page) => $page->where('members.total', 1)->where('invitations.total', 0));

    $this->actingAs($this->owner)
        ->get(route('tenant.members.index', [$this->tenant, 'q' => 'carla@acme']))
        ->assertInertia(fn (Assert $page) => $page->where('members.total', 0)->where('invitations.data.0.name', 'Carla'));

    $this->actingAs($this->owner)
        ->get(route('tenant.members.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page->where('filters.q', '')->where('members.total', 3)->where('invitations.total', 2));
});

it('shows the people or the open invitations, with how many of each the search found', function (?string $view, string $shown): void {
    TenantMembership::factory()->for($this->tenant)->for(User::factory()->create(['name' => 'Beto RH']))->hr()->create();
    TenantInvitation::factory()->for($this->tenant)->role(TenantRole::Viewer)->create(['name' => 'Carla']);

    $this->actingAs($this->owner)
        ->get(route('tenant.members.index', [$this->tenant, 'view' => $view]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['q' => '', 'view' => $shown])
            ->where('members.total', 2)
            ->where('invitations.total', 1));
})->with([
    'by default' => [null, 'members'],
    'the people' => ['members', 'members'],
    'the invitations' => ['invitations', 'invitations'],
    'a view that does not exist' => ['archived', 'members'],
]);

it('keeps the search in the links of each page', function (): void {
    foreach (range(1, 26) as $index) {
        TenantMembership::factory()->for($this->tenant)->for(User::factory()->create(['name' => sprintf('Aaa %02d', $index)]))->viewer()->create();
    }

    $this->actingAs($this->owner)
        ->get(route('tenant.members.index', [$this->tenant, 'q' => 'aaa', 'members' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('members.total', 26)
            ->has('members.data', 1)
            ->where('members.data.0.name', 'Aaa 26')
            ->where('members.prev_page_url', fn (string $url): bool => str_contains($url, 'q=aaa')));
});

it('is only for the owner', function (TenantRole $role): void {
    $this->actingAs(memberOf($this->tenant, $role))
        ->get(route('tenant.members.index', $this->tenant))
        ->assertForbidden();
})->with([TenantRole::Hr, TenantRole::Viewer]);

it('answers 404 to someone outside the company', function (): void {
    $this->actingAs(ownerOf(Tenant::factory()->create()))
        ->get(route('tenant.members.index', $this->tenant))
        ->assertNotFound();
});

it('invites a person with a role and emails them the link', function (TenantRole $role): void {
    Log::spy();

    $this->actingAs($this->owner)
        ->post(route('tenant.members.invitations.store', $this->tenant), ['name' => 'Ana Pérez', 'email' => ' Ana@Acme.MX ', 'role' => $role->value])
        ->assertRedirect(route('tenant.members.index', [$this->tenant, 'view' => 'invitations']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Invitación enviada.']]);

    $invitation = TenantInvitation::query()->sole();

    expect($invitation->only(['tenant_id', 'role_id', 'name', 'email', 'invited_by']))->toBe([
        'tenant_id' => $this->tenant->id, 'role_id' => Spatie\Permission\Models\Role::findByName($role->value)->id, 'name' => 'Ana Pérez', 'email' => 'ana@acme.mx', 'invited_by' => $this->owner->id,
    ])->and($invitation->expires_at->toIso8601String())->toBe('2026-11-05T18:00:00+00:00');

    $subject = Illuminate\Support\Str::before($this->owner->name, ' ').' te invitó a Acme en Humetría';
    Notification::assertSentOnDemand(InvitationEmail::class, function (InvitationEmail $email, array $channels, AnonymousNotifiable $notifiable) use ($invitation, $subject): bool {
        $mail = $email->toMail($notifiable);

        return $notifiable->routes['mail'] === 'ana@acme.mx'
            && $mail->subject === $subject
            && TenantInvitation::hashToken(basename($mail->actionUrl ?? '')) === $invitation->token_hash;
    });

    Log::shouldHaveReceived('info')->with('tenant_invitation.sent', ['tenant_id' => $this->tenant->id, 'invitation_id' => $invitation->id, 'user_id' => $this->owner->id, 'role' => $role->value]);

    $entry = AuditEntry::query()->sole();

    expect($entry->event)->toBe('tenant_invitation.sent')
        ->and($entry->metadata)->toEqual(['tenant_id' => $this->tenant->id, 'role' => $role->value])
        ->and(auditContent($entry))->not->toContain('ana@acme.mx');
})->with([TenantRole::Hr, TenantRole::Viewer]);

it('validates the invitation', function (array $payload, string $field, string $message): void {
    TenantMembership::factory()->for($this->tenant)->for(User::factory()->create(['email' => 'beto@acme.mx']))->hr()->create();
    TenantInvitation::factory()->for($this->tenant)->role(TenantRole::Hr)->create(['email' => 'carla@acme.mx']);

    $this->actingAs($this->owner)
        ->post(route('tenant.members.invitations.store', $this->tenant), ['name' => 'Ana', 'email' => 'ana@acme.mx', 'role' => 'hr', ...$payload])
        ->assertSessionHasErrors([$field => $message]);

    expect(TenantInvitation::query()->count())->toBe(1);
})->with([
    'owner role' => [['role' => 'owner'], 'role', 'Elige RH o Consulta.'],
    'unknown role' => [['role' => 'admin'], 'role', 'Elige RH o Consulta.'],
    'member already' => [['email' => 'BETO@acme.mx'], 'email', 'Esa persona ya tiene acceso a esta empresa.'],
    'the owner' => [['email' => 'olga@acme.mx'], 'email', 'Esa persona ya tiene acceso a esta empresa.'],
    'open invitation' => [['email' => 'carla@acme.mx'], 'email', 'Ya hay una invitación abierta para ese correo.'],
    'bad email' => [['email' => 'ana'], 'email', 'El campo correo electrónico debe ser un correo electrónico válido.'],
    'no name' => [['name' => ''], 'name', 'El campo nombre es obligatorio.'],
]);

it('lets an email with an open invitation in another company be invited here', function (): void {
    TenantInvitation::factory()->role(TenantRole::Hr)->create(['email' => 'ana@acme.mx']);

    $this->actingAs($this->owner)
        ->post(route('tenant.members.invitations.store', $this->tenant), ['name' => 'Ana', 'email' => 'ana@acme.mx', 'role' => 'viewer'])
        ->assertSessionHasNoErrors();
});

it('does not let hr or a viewer invite', function (TenantRole $role): void {
    $this->actingAs(memberOf($this->tenant, $role))
        ->post(route('tenant.members.invitations.store', $this->tenant), ['name' => 'Ana', 'email' => 'ana@acme.mx', 'role' => 'hr'])
        ->assertForbidden();

    expect(TenantInvitation::query()->count())->toBe(0);
})->with([TenantRole::Hr, TenantRole::Viewer]);

it('resends and cancels a member invitation of the company', function (): void {
    $invitation = TenantInvitation::factory()->for($this->tenant)->role(TenantRole::Hr)->create(['expires_at' => now()->addDay()]);
    $oldHash = $invitation->token_hash;

    $this->actingAs($this->owner)
        ->post(route('tenant.members.invitations.resend', [$this->tenant, $invitation->id]))
        ->assertRedirect(route('tenant.members.index', [$this->tenant, 'view' => 'invitations']))
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Invitación reenviada.']]);

    expect($invitation->refresh()->token_hash)->not->toBe($oldHash)
        ->and($invitation->expires_at->toIso8601String())->toBe('2026-11-05T18:00:00+00:00');
    Notification::assertSentOnDemandTimes(InvitationEmail::class, 1);

    $this->actingAs($this->owner)
        ->delete(route('tenant.members.invitations.cancel', [$this->tenant, $invitation->id]))
        ->assertRedirect(route('tenant.members.index', [$this->tenant, 'view' => 'invitations']))
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Invitación cancelada.']]);

    expect($invitation->refresh()->cancelled_at)->not->toBeNull();
});

it('answers 404 to the invitation of another company or to the owner invitation', function (string $action): void {
    $foreign = TenantInvitation::factory()->role(TenantRole::Hr)->create();
    $ownerInvitation = TenantInvitation::factory()->for($this->tenant)->create();
    $send = fn (TenantInvitation $invitation) => $action === 'resend'
        ? $this->actingAs($this->owner)->post(route('tenant.members.invitations.resend', [$this->tenant, $invitation->id]))
        : $this->actingAs($this->owner)->delete(route('tenant.members.invitations.cancel', [$this->tenant, $invitation->id]));

    $send($foreign)->assertNotFound();
    $send($ownerInvitation)->assertNotFound();

    expect($foreign->refresh()->cancelled_at)->toBeNull()
        ->and($ownerInvitation->refresh()->cancelled_at)->toBeNull();
})->with(['resend', 'cancel']);

it('says an invitation is no longer open once it closed and its role was deleted', function (string $action): void {
    $closed = TenantInvitation::factory()->for($this->tenant)->cancelled()->create(['role_id' => null]);

    ($action === 'resend'
        ? $this->actingAs($this->owner)->post(route('tenant.members.invitations.resend', [$this->tenant, $closed->id]))
        : $this->actingAs($this->owner)->delete(route('tenant.members.invitations.cancel', [$this->tenant, $closed->id])))
        ->assertRedirect(route('tenant.members.index', [$this->tenant, 'view' => 'invitations']))
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'error', 'message' => 'Esta invitación ya no está abierta.']]);
})->with(['resend', 'cancel']);

it('names each company role by what it does (rediseño v2, decisión A6)', function (): void {
    expect(array_map(fn (TenantRole $role): string => $role->label(), TenantRole::cases()))->toBe([
        'Administra todo', 'Ayuda con las rutas', 'Solo consulta', 'Comisión de seguridad e higiene', 'Atención de quejas', 'Contabilidad', 'Reclutamiento',
    ]);
});

it('counts the open invitations of the company, not the accepted, cancelled, expired or another company\'s', function (): void {
    TenantInvitation::factory()->for($this->tenant)->role(TenantRole::Viewer)->create();
    TenantInvitation::factory()->for($this->tenant)->role(TenantRole::Viewer)->accepted()->create();
    TenantInvitation::factory()->for($this->tenant)->role(TenantRole::Viewer)->cancelled()->create();
    TenantInvitation::factory()->for($this->tenant)->role(TenantRole::Viewer)->create(['expires_at' => now()]);
    TenantInvitation::factory()->create();
    workIn($this->tenant);

    expect(resolve(Members::class)->pendingInvitations())->toBe(1);
});

it('reads the list in the same number of queries however many people and invitations it shows', function (int $people): void {
    $own = app(App\Modules\Tenancy\Actions\CreateCompanyRole::class)->handle($this->tenant, 'Auditoría', ['view-dashboard'], null, $this->owner);

    foreach (range(1, $people) as $index) {
        TenantMembership::factory()->for($this->tenant)->for(User::factory()->create())->viewer()->create();
        TenantInvitation::factory()->for($this->tenant)->role($index % 2 === 0 ? $own : TenantRole::Hr)->create(['email' => "persona{$index}@acme.mx"]);
    }

    $this->actingAs($this->owner->fresh());
    $this->expectsDatabaseQueryCount(QUERIES_OF_THE_MEMBERS_PAGE);

    $this->get(route('tenant.members.index', $this->tenant))->assertOk();
})->with([1, 4]);

// Measured, then fixed so that a query per person, invitation or role breaks the test. +1: the permissions besides the role.
const QUERIES_OF_THE_MEMBERS_PAGE = 20;

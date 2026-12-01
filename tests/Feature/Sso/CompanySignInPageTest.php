<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Enums\TenantRestriction;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\CompanySignIn;
use Inertia\Testing\AssertableInertia as Assert;

mutates(CompanySignIn::class);

// M4 (docs/marca-compartida): the sign-in of one company, with its logo, accent and name, that lands in it. The form is Fortify's
// own (login.store): passwords, passkeys, 2FA and their throttles are the general sign-in's.

it('shows the sign-in of the company in the address, with its brand and nothing of anybody', function (): void {
    Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar', 'brand_color' => '#1f3a8a']);

    $this->get('/admin/acme/login')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page
            ->component('sso/company-login')
            ->where('brand.name', 'Grupo Altamar')
            ->whereNot('brand.css', null)
            ->where('canResetPassword', true)
            ->where('sso', null)
            ->where('auth.user', null)
            ->where('tenant', null));
});

it('answers the same 404 for a company that does not exist and for one a person suspended or archived', function (string $slug): void {
    Tenant::factory()->suspended()->create(['slug' => 'suspendida']);
    Tenant::factory()->archived()->create(['slug' => 'archivada']);

    $this->get("/admin/{$slug}/login")->assertNotFound();
})->with(['nadie', 'suspendida', 'archivada']);

it('still opens for a company whose trial ended: its people sign in to read what it says', function (): void {
    Tenant::factory()->inTrial(now()->subYear())->create(['slug' => 'acme']);

    $this->get('/admin/acme/login')->assertOk();
});

it('lands the person who signs in through it in the company', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    $member = memberOf($tenant, TenantRole::Hr);

    $this->get('/admin/acme/login')->assertOk();

    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])
        ->assertRedirect(route('tenant.dashboard', 'acme'));
    $this->assertAuthenticatedAs($member);
});

it('keeps where the person was already going, such as an invitation', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    $member = memberOf($tenant, TenantRole::Hr);
    redirect()->setIntendedUrl('/admin/invitations/abc');

    $this->get('/admin/acme/login')->assertOk();

    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])
        ->assertRedirect('/admin/invitations/abc');
});

it('lands in the company whose sign-in the person used last, not in one whose sign-in they opened before', function (): void {
    Tenant::factory()->create(['slug' => 'acme']);
    $member = memberOf(Tenant::factory()->create(['slug' => 'beta']), TenantRole::Hr);

    $this->get('/admin/acme/login')->assertOk();
    $this->get('/admin/beta/login')->assertOk();

    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])
        ->assertRedirect(route('tenant.dashboard', 'beta'));
});

it('keeps an invitation over the sign-in of one company and then of another', function (): void {
    Tenant::factory()->create(['slug' => 'acme']);
    $member = memberOf(Tenant::factory()->create(['slug' => 'beta']), TenantRole::Hr);
    redirect()->setIntendedUrl('/admin/invitations/abc');

    $this->get('/admin/acme/login')->assertOk();
    $this->get('/admin/beta/login')->assertOk();

    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])
        ->assertRedirect('/admin/invitations/abc');
});

it('sends whoever is already signed in into the company', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);

    $this->actingAs(memberOf($tenant, TenantRole::Hr))
        ->get('/admin/acme/login')
        ->assertRedirect(route('tenant.dashboard', 'acme'));
});

it('offers the company\'s single sign-on only when it can be used', function (): void {
    ssoReady('acme');
    Tenant::factory()->create(['slug' => 'beta']);

    $this->get('/admin/acme/login')->assertInertia(fn (Assert $page) => $page->where('sso', route('sso.start', 'acme')));
    $this->get('/admin/beta/login')->assertInertia(fn (Assert $page) => $page->where('sso', null));
});

it('says the same as the general sign-in, whether the email is of the company, of another one or of nobody', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    $member = memberOf($tenant, TenantRole::Hr);
    $stranger = memberOf(Tenant::factory()->create(), TenantRole::Hr);

    $answers = collect([$member->email, $stranger->email, 'nadie@acme.mx'])->map(function (string $email): array {
        $this->get('/admin/acme/login');
        $response = $this->post(route('login.store'), ['email' => $email, 'password' => 'otra-cosa']);

        return [$response->status(), $response->headers->get('Location'), json_encode(session('errors'))];
    });

    expect($answers->map(fn (array $answer): string => (string) json_encode($answer))->unique())->toHaveCount(1)
        ->and($answers->first()[1])->toBe(url('/admin/acme/login'))
        ->and($answers->first()[2])->toContain('Estas credenciales');
    $this->assertGuest();
});

it('leaves the general sign-in as it was', function (): void {
    Tenant::factory()->create(['slug' => 'acme']);
    $user = User::factory()->create();

    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->component('auth/login')->where('brand', null));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
});

it('takes the person to the page of the company an email linked, once signed in', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    $member = memberOf($tenant, TenantRole::Hr);
    redirect()->setIntendedUrl('/admin/invitations/vieja');

    $this->get('/admin/acme/login?to=/admin/acme/complaints?estado=abiertos')->assertOk();

    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])
        ->assertRedirect(url('/admin/acme/complaints?estado=abiertos'));
});

it('sends whoever is already signed in straight to the page the email linked', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);

    $this->actingAs(memberOf($tenant, TenantRole::Hr))
        ->get('/admin/acme/login?to=/admin/acme/complaints')
        ->assertRedirect(url('/admin/acme/complaints'));
});

it('goes nowhere but into the company in the address, whatever the link says', function (string $to): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    Tenant::factory()->create(['slug' => 'acmex']);

    $this->actingAs(memberOf($tenant, TenantRole::Hr))
        ->get('/admin/acme/login?to='.urlencode($to))
        ->assertRedirect(route('tenant.dashboard', 'acme'));
})->with([
    'another host' => 'https://evil.test/admin/acme/complaints',
    'a host without a scheme' => '//evil.test/admin/acme',
    'a doubled slash inside' => '/admin/acme//evil.test',
    'a backslash' => '/admin/acme/\\evil.test',
    'another company' => '/admin/beta/complaints',
    'a company whose slug starts the same' => '/admin/acmex/complaints',
    'outside the panel' => '/me/acme',
    'a space' => '/admin/acme/ x',
]);

it('does not carry the company into the general sign-in: whoever leaves for it lands where the general sign-in sends them', function (string $entry): void {
    Tenant::factory()->create(['slug' => 'acme']);
    $stranger = memberOf(Tenant::factory()->create(['slug' => 'beta']), TenantRole::Hr);

    $this->get($entry)->assertOk();
    $this->get(route('login'))->assertOk();

    $this->post(route('login.store'), ['email' => $stranger->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
})->with(['the sign-in' => '/admin/acme/login', 'the sign-in of an email' => '/admin/acme/login?to=/admin/acme/complaints']);

it('keeps, on the general sign-in, where the person was going before the company\'s sign-in', function (): void {
    $member = memberOf(Tenant::factory()->create(['slug' => 'acme']), TenantRole::Hr);
    redirect()->setIntendedUrl('/admin/invitations/abc');

    $this->get('/admin/acme/login')->assertOk();
    $this->get(route('login'))->assertOk();

    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])
        ->assertRedirect('/admin/invitations/abc');
});

it('keeps, on the general sign-in, the page of the panel that sent a guest there', function (): void {
    $member = memberOf(Tenant::factory()->create(['slug' => 'acme']), TenantRole::Hr);

    $this->get('/admin/acme/login')->assertOk();
    $this->get('/admin/acme/complaints')->assertRedirect();
    $this->get(route('login'))->assertOk();

    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])
        ->assertRedirect(url('/admin/acme/complaints'));
});

it('keeps the company\'s brand on the 2FA challenge of a sign-in started there, whoever signs in', function (bool $ofTheCompany): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar']);
    $user = $ofTheCompany ? memberOf($tenant, TenantRole::Hr) : User::factory()->create();
    $user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

    $this->get('/admin/acme/login');
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));

    $this->get(route('two-factor.login'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('auth/two-factor-challenge')
        ->where('brand.name', 'Grupo Altamar')
        ->where('tenant', null)
        ->where('auth.user', null));
})->with(['of the company' => true, 'of nobody' => false]);

it('leaves the 2FA challenge of the general sign-in, and of a company withdrawn meanwhile, as it was', function (bool $withdrawn): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    $user = User::factory()->withTwoFactor()->create();

    if ($withdrawn) {
        $this->get('/admin/acme/login');
        $tenant->forceFill(['restriction' => TenantRestriction::Suspended, 'restriction_reason' => 'Suspendida', 'restricted_at' => now()])->save();
    } else {
        $this->get('/admin/acme/login');
        $this->get(route('login'));
    }

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->get(route('two-factor.login'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('auth/two-factor-challenge')
        ->where('brand', null));
})->with(['the general sign-in' => false, 'a company suspended meanwhile' => true]);

it('brings a refused single sign-on started at the company\'s sign-in back to it, with the same words', function (): void {
    [$tenant] = ssoReady();
    idpAnswers(['email' => 'nadie@acme.mx']);

    $this->get('/admin/acme/login');

    ssoCallback($tenant)
        ->assertRedirect(route('company.login', 'acme'))
        ->assertSessionHasErrors(['sso' => 'No pudimos iniciar tu sesión con SSO. Si el problema sigue, pide ayuda a quien administra tu cuenta.']);
});

it('sends a refusal of another company\'s single sign-on to the general sign-in, as before', function (): void {
    [$tenant] = ssoReady('beta', 'beta.mx', 'https://idp.acme.test');
    Tenant::factory()->create(['slug' => 'acme']);
    idpAnswers(['email' => 'nadie@beta.mx']);

    $this->get('/admin/acme/login');

    ssoCallback($tenant)->assertRedirect(route('login'))->assertSessionHasErrors('sso');
});

it('sends a guest who opens a page of a company to that company\'s sign-in, and back to the page once signed in', function (): void {
    $member = memberOf(Tenant::factory()->create(['slug' => 'acme']), TenantRole::Hr);

    $this->get('/admin/acme/complaints?estado=abiertos')->assertRedirect(route('company.login', 'acme'));
    $this->get(route('company.login', 'acme'))->assertOk();
    expect(CompanySignIn::slug(session()->driver()))->toBe('acme');

    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])
        ->assertRedirect(url('/admin/acme/complaints?estado=abiertos'));
});

it('sends a guest of a company that does not exist, or was suspended or archived, to the same 404 its sign-in gives', function (string $slug): void {
    Tenant::factory()->suspended()->create(['slug' => 'suspendida']);
    Tenant::factory()->archived()->create(['slug' => 'archivada']);

    $this->get("/admin/{$slug}/complaints")->assertRedirect(route('company.login', $slug));
    $this->get(route('company.login', $slug))->assertNotFound();
})->with(['nadie', 'suspendida', 'archivada']);

it('keeps sending a guest of any page outside a company to the general sign-in', function (string $path): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);

    $this->get(str_replace('{id}', (string) $tenant->id, $path))->assertRedirect(route('login'));
})->with(['the panel' => '/admin', 'the console of a company' => '/admin/companies/{id}']);

it('answers 401 to a guest who asks a page of a company for JSON', function (): void {
    Tenant::factory()->create(['slug' => 'acme']);

    $this->getJson('/admin/acme/complaints')->assertUnauthorized();
});

it('sends a guest of an address that could never be a company to the general sign-in', function (string $slug): void {
    $this->get("/admin/{$slug}/complaints")->assertRedirect(route('login'));
})->with(['capital letters' => 'ACME', 'an underscore' => 'a_b']);

it('sends a guest who visits a page of a company from the panel itself to that company\'s sign-in', function (): void {
    Tenant::factory()->create(['slug' => 'acme']);

    $this->get('/admin/acme/complaints', ['X-Inertia' => 'true'])->assertRedirect(route('company.login', 'acme'));
});

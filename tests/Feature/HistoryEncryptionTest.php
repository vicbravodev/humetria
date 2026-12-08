<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Responses\LogoutResponse;
use App\Models\User;

mutates(HandleInertiaRequests::class, LogoutResponse::class);

/*
 * What the panel shows stays out of reach of whoever uses the device next: the browser keeps each page of the panel in its
 * history encrypted (Inertia), and signing out forgets the key, so «Atrás» asks the server again and finds the login. The
 * pages without an account (a survey, the landing) are kept as they are: nothing of anybody's in them.
 */

/** @return array<string, mixed> */
function inertiaPageOf(Illuminate\Testing\TestResponse $response): array
{
    $page = $response->viewData('page');

    return is_array($page) ? $page : [];
}

it('keeps every page under /admin encrypted in the browser history, the login included', function (): void {
    $panel = signInToPanel();

    expect(inertiaPageOf($this->get($panel)->assertOk())['encryptHistory'] ?? false)->toBeTrue();
    auth()->logout();
    expect(inertiaPageOf($this->get(route('login'))->assertOk())['encryptHistory'] ?? false)->toBeTrue();
});

it('keeps the pages outside the panel as they are', function (): void {
    expect(inertiaPageOf($this->get(route('home'))->assertOk()))->not->toHaveKey('encryptHistory');
});

it('forgets the key of the history when the person signs out', function (): void {
    $this->actingAs(User::factory()->create())->post(route('logout'))->assertRedirect(route('home'));

    expect(inertiaPageOf($this->get(route('home')))['clearHistory'] ?? false)->toBeTrue()
        ->and(inertiaPageOf($this->get(route('home'))))->not->toHaveKey('clearHistory');
});

it('forgets the key when someone signs out to take an invitation with another account', function (): void {
    $token = Illuminate\Support\Str::random(64);
    App\Modules\Tenancy\Models\TenantInvitation::factory()->withToken($token)->create(['email' => 'ana@acme.mx']);

    $this->actingAs(User::factory()->create(['email' => 'beto@otra.mx']))
        ->post(route('invitations.switch-account', $token))
        ->assertRedirect(route('invitations.show', $token));

    expect(inertiaPageOf($this->get(route('invitations.show', $token)))['clearHistory'] ?? false)->toBeTrue();
});

it('forgets the key when the person deletes their account', function (): void {
    $this->actingAs(User::factory()->create())->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('home'));

    expect(inertiaPageOf($this->get(route('home')))['clearHistory'] ?? false)->toBeTrue();
});

it('keeps the pages of the person under /me encrypted too: their week, marks and hours', function (): void {
    $tenant = App\Modules\Tenancy\Models\Tenant::factory()->create(['slug' => 'acme']);
    workIn($tenant);

    expect(inertiaPageOf($this->get('/me/acme/week')->assertOk())['encryptHistory'] ?? false)->toBeTrue()
        ->and(inertiaPageOf($this->get('/me/acme/punch')->assertOk())['encryptHistory'] ?? false)->toBeTrue()
        ->and(inertiaPageOf($this->get('/me/acme')->assertOk())['encryptHistory'] ?? false)->toBeTrue();
});

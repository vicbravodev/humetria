<?php

declare(strict_types=1);

use App\Modules\Sso\Contracts\SsoSession;
use App\Modules\Sso\Support\SessionSsoSession;

mutates(SessionSsoSession::class);

/*
 * Whether this session came in through a single sign-on provider, for other modules: the mark counts only for whom it was left.
 */

it('says yes for the person who came in through the provider of the company', function (): void {
    [$tenant, , $member] = ssoReady();
    idpAnswers();

    ssoCallback($tenant)->assertRedirect();

    expect(resolve(SsoSession::class)->signedIn($member->id))->toBeTrue();
});

it('says no without the mark, and for anyone but whom it was left for', function (): void {
    expect(resolve(SsoSession::class)->signedIn(7))->toBeFalse();

    session(['sso.user_id' => 7]);

    expect(resolve(SsoSession::class)->signedIn(7))->toBeTrue()
        ->and(resolve(SsoSession::class)->signedIn(8))->toBeFalse();
});

it('says yes for a staff member who came in through the provider of the platform, and drops the companies a sign-in before left', function (): void {
    config(['sso.staff' => ['issuer' => 'https://accounts.google.com', 'client_id' => 'humetria-staff', 'client_secret' => 'secret', 'domain' => 'humetria.mx']]);
    $staff = superadmin();
    $staff->forceFill(['email' => 'yo@humetria.mx'])->save();
    idpAnswers(['aud' => 'humetria-staff', 'email' => 'yo@humetria.mx'], issuer: 'https://accounts.google.com');

    $this->withSession(['sso.staff_nonce' => 'n-1', 'state' => 'st-1', 'code_verifier' => 'v-1', 'sso.user_id' => $staff->id + 1000, 'sso.tenants' => ['otra-empresa']])
        ->get(route('sso.staff.callback', ['code' => 'c-1', 'state' => 'st-1']))
        ->assertRedirect();

    expect(resolve(SsoSession::class)->signedIn($staff->id))->toBeTrue()
        ->and(session('sso.tenants'))->toBe([]);
});

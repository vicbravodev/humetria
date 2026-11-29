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

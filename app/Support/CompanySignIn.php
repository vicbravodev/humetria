<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Session\Session;

/**
 * That this session's sign-in started at a company's own (M4, `company.login`): its 2FA challenge and its SSO refusals stay
 * in the company's name. Leaving for the general sign-in forgets the company and the destination only it set, so whoever
 * signs in there lands where the general sign-in sends them; opening another company's sign-in forgets them as well.
 */
final class CompanySignIn
{
    private const string SLUG = 'company_sign_in.slug';

    private const string INTENDED = 'company_sign_in.intended';

    public static function start(Session $session, string $slug, ?string $intended): void
    {
        $session->put([self::SLUG => $slug, self::INTENDED => $intended]);
    }

    public static function slug(Session $session): ?string
    {
        $slug = $session->get(self::SLUG);

        return is_string($slug) ? $slug : null;
    }

    public static function leave(Session $session): void
    {
        $intended = $session->get(self::INTENDED);

        if (is_string($intended) && $session->get('url.intended') === $intended) {
            $session->forget('url.intended');
        }

        $session->forget('company_sign_in');
    }
}

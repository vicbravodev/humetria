<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A company's email that sends someone into its panel goes through the company's own sign-in (M4, `company.login`), which
 * takes them to that page once they are in, or at once with a session. Every other link (an invitation, the portal,
 * another company, another host, an email of no company) is left as it is.
 */
final class CompanySignInLink
{
    public static function to(string $url, ?string $slug): string
    {
        $app = rtrim(url('/'), '/');

        if ($slug === null || ! str_starts_with($url, $app.'/')) {
            return $url;
        }

        $path = substr($url, strlen($app));

        return self::within($path, $slug) ? route('company.login', ['tenant' => $slug, 'to' => $path]) : $url;
    }

    /** Whether a path (with its query) is a page of the panel of that company, and nothing that could lead elsewhere. */
    public static function within(string $path, string $slug): bool
    {
        return preg_match('#^/admin/'.preg_quote($slug, '#').'(?:[/?][^\s\\\\]*)?$#', $path) === 1 && ! str_contains($path, '//');
    }
}

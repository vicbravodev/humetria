<?php

declare(strict_types=1);

namespace App\Http;

/**
 * The only pages search engines may index. Everything else is `noindex` by default (see SecurityHeaders), so a new
 * route is born hidden and becomes indexable only by being named here.
 */
final class IndexablePages
{
    /** @var list<string> */
    public const array ROUTES = [
        'home',
        'privacy-notice',
        'roadmap',
        'tools.nom_035',
        'tools.nom_037',
        'tools.ley_silla',
        'tools.complaints',
        'tools.compensation',
        'tools.attendance',
        'tools.leave',
        'tools.org_chart',
        'tools.engagement',
        'guides.workday-2027',
        'blog.index',
    ];

    /**
     * Routes with a parameter, so they cannot be listed in the static sitemap: the blog lists its articles in its own, and
     * each company's careers pages (Reclutamiento) are found through Google for Jobs and the Indexing API.
     */
    public const array WITH_PARAMETERS = ['blog.show', 'careers.index', 'careers.show'];

    public static function includes(?string $routeName): bool
    {
        return $routeName !== null && (in_array($routeName, self::ROUTES, true) || in_array($routeName, self::WITH_PARAMETERS, true));
    }
}

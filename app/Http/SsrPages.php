<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The only pages rendered in Node (server-side rendering), deny by default: a route name and the component it serves.
 * Everything else, whoever asks, is rendered by the browser as before. Not derived from IndexablePages: a page may be
 * indexable without being rendered in Node, and the other way round never.
 */
final class SsrPages
{
    /** @var array<string, string> route name => component */
    public const array ALLOWED = [
        'home' => 'landing', // @pest-mutate-ignore: RemoveArrayItem
        'privacy-notice' => 'privacy-notice', // @pest-mutate-ignore: RemoveArrayItem
        'tools.nom_035' => 'tool', // @pest-mutate-ignore: RemoveArrayItem
        'tools.nom_037' => 'tool', // @pest-mutate-ignore: RemoveArrayItem
        'tools.ley_silla' => 'tool', // @pest-mutate-ignore: RemoveArrayItem
        'tools.complaints' => 'tool', // @pest-mutate-ignore: RemoveArrayItem
        'tools.compensation' => 'tool', // @pest-mutate-ignore: RemoveArrayItem
        'tools.attendance' => 'tool', // @pest-mutate-ignore: RemoveArrayItem
        'tools.leave' => 'tool', // @pest-mutate-ignore: RemoveArrayItem
        'tools.org_chart' => 'tool', // @pest-mutate-ignore: RemoveArrayItem
        'tools.engagement' => 'tool', // @pest-mutate-ignore: RemoveArrayItem
        'tools.recruitment' => 'tool', // @pest-mutate-ignore: RemoveArrayItem
        'tools.onboarding' => 'tool', // @pest-mutate-ignore: RemoveArrayItem
        'tools.expenses' => 'tool', // @pest-mutate-ignore: RemoveArrayItem
        'tools.surveys' => 'tool', // @pest-mutate-ignore: RemoveArrayItem
        'guides.workday-2027' => 'guide', // @pest-mutate-ignore: RemoveArrayItem
        'blog.index' => 'blog/index', // @pest-mutate-ignore: RemoveArrayItem
        'blog.show' => 'blog/show', // @pest-mutate-ignore: RemoveArrayItem
        'careers.index' => 'recruitment/public/careers', // @pest-mutate-ignore: RemoveArrayItem
        'careers.show' => 'recruitment/public/vacancy', // @pest-mutate-ignore: RemoveArrayItem
    ];

    /** Set for a few seconds after Node could not be reached, so a stuck Node does not cost every visit its timeout. */
    public const string CIRCUIT_KEY = 'ssr:circuit-open';

    public const int CIRCUIT_SECONDS = 30; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * @param  array<string, mixed>  $page  the Inertia page about to be rendered
     */
    public static function allows(Request $request, array $page): bool
    {
        if (! config('inertia.ssr.enabled') || $request->user() !== null || Cache::has(self::CIRCUIT_KEY)) {
            return false;
        }

        $routeName = $request->route()?->getName();

        return is_string($routeName)
            && ($page['component'] ?? null) === (self::ALLOWED[$routeName] ?? false);
    }
}

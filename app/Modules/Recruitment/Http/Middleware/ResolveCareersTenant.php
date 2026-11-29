<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Middleware;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Data\CompanySummary;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Works inside the company of a public careers address, before anything else of the request: today its slug in the path,
 * tomorrow its own domain (the one place that changes). A company that does not exist, is blocked or has no Reclutamiento
 * gives the same 404 on every careers route: the list, a vacancy, applying and the candidate's link.
 */
final readonly class ResolveCareersTenant
{
    public const string ATTRIBUTE = 'careers_company';

    public function __construct(private Companies $companies) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('company');
        $company = is_string($slug) ? $this->companies->enterBySlug($slug) : null;

        abort_if($company === null || $company->stopped('recruitment'), 404);

        $request->attributes->set(self::ATTRIBUTE, $company);

        return $next($request);
    }

    public static function company(Request $request): CompanySummary
    {
        $company = $request->attributes->get(self::ATTRIBUTE);

        abort_unless($company instanceof CompanySummary, 404);

        return $company;
    }
}

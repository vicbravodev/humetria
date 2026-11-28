<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Recruitment\Actions\Apply;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Http\Middleware\GuardApplication;
use App\Modules\Recruitment\Http\Middleware\ResolveCareersTenant;
use App\Modules\Recruitment\Http\Requests\ApplyRequest;
use App\Modules\Recruitment\Support\CareersBoard;
use App\Modules\Recruitment\Support\PublicVacancies;
use App\Modules\Recruitment\Support\PublicVacancyPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public careers pages of a company, without an account, a session or a cookie: its job board and each open vacancy.
 * Nothing is read from the request but the address and the filters of the list, and the form of an application.
 */
final class CareersController extends Controller
{
    public function index(Request $request, CareersBoard $board): Response
    {
        $filters = [];

        foreach (['q', 'center', 'area', 'mode'] as $key) {
            $value = $request->query($key);
            $filters[$key] = is_string($value) ? mb_substr(trim($value), 0, 120) : '';
        }

        return Inertia::render('recruitment/public/careers', $board->show(ResolveCareersTenant::company($request), $filters))->toResponse($request);
    }

    /** A vacancy that was public and no longer takes applications says so with 410 (Gone): Google drops it from its results. */
    public function show(Request $request, string $company, string $vacancy, PublicVacancies $vacancies, PublicVacancyPage $page): Response
    {
        $summary = ResolveCareersTenant::company($request);
        $found = $vacancies->find($vacancy);

        // A draft never published never had a public page: nothing of it, not even its title, is said.
        abort_if($found === null || $found->published_at === null, 404);

        if ($found->status !== VacancyStatus::Open) {
            return Inertia::render('recruitment/public/closed', [
                'company' => $summary->tradeName,
                'title' => $found->title,
                'boardUrl' => PublicVacancies::boardUrl($summary),
            ])->toResponse($request)->setStatusCode(410);
        }

        return Inertia::render('recruitment/public/vacancy', $page->show($found, $summary))->toResponse($request);
    }

    /**
     * An application from the form of the vacancy's page, as JSON: no redirection, no flash and no session. GuardApplication
     * found the vacancy open; the answer is the same whether the person was known or not.
     */
    public function apply(ApplyRequest $request, Apply $apply): JsonResponse
    {
        $apply->handle(GuardApplication::vacancy($request), $request->applicant());

        return new JsonResponse(GuardApplication::RECEIVED, 201);
    }
}

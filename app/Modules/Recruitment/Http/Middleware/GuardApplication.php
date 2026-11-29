<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Middleware;

use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\PublicVacancies;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * What stands before an application is read, in the company ResolveCareersTenant entered: the vacancy of the address, as
 * its page answers it (a draft never published, an internal or unknown one is 404; a paused or closed one, 410), and a
 * hidden field a person never fills. A bot that filled it gets the same answer as a real application, and nothing is kept.
 */
final readonly class GuardApplication
{
    public const string HONEYPOT = 'website';

    public const string ATTRIBUTE = 'careers_vacancy';

    /** What every application gets back, new candidate or known, and the bot too. */
    public const array RECEIVED = ['received' => true]; // @pest-mutate-ignore: RemoveArrayItem,TrueToFalse

    public function __construct(private PublicVacancies $vacancies) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('vacancy');
        $vacancy = is_string($slug) ? $this->vacancies->find($slug) : null;

        if ($vacancy === null || $vacancy->published_at === null) {
            return new JsonResponse(['message' => 'Esta vacante no existe.'], 404);
        }

        if ($vacancy->status !== VacancyStatus::Open) {
            return new JsonResponse(['message' => 'Esta vacante ya no recibe postulaciones.'], 410);
        }

        if ($request->filled(self::HONEYPOT)) {
            Log::info('recruitment.application_spam_blocked', ['vacancy_id' => $vacancy->id, 'reason' => 'honeypot']);

            return new JsonResponse(self::RECEIVED, 201);
        }

        $request->attributes->set(self::ATTRIBUTE, $vacancy);

        return $next($request);
    }

    public static function vacancy(Request $request): Vacancy
    {
        $vacancy = $request->attributes->get(self::ATTRIBUTE);

        abort_unless($vacancy instanceof Vacancy, 404);

        return $vacancy;
    }
}

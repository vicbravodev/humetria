<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Portal;

use App\Modules\Recruitment\Actions\ApplyInternally;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\InternalVacancies;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Vacantes internas» in the person's portal: the open vacancies for the company's own people and «Postularme». The session
 * says who they are; a vacancy that is not for the company's people is a 404.
 */
final readonly class InternalVacanciesController
{
    public function __construct(private WorkerSession $session) {}

    /** The open vacancies, without a recent proof. */
    public function index(string $tenant, InternalVacancies $page): Response
    {
        return $this->render($tenant, $page, false);
    }

    /** The same with the person's applications and how each stands, behind a recent proof (worker.proof). */
    public function mine(string $tenant, InternalVacancies $page): Response
    {
        return $this->render($tenant, $page, true);
    }

    public function apply(string $tenant, string $vacancy, ApplyInternally $apply): RedirectResponse
    {
        // One for the company's people that stopped taking applications is the action's refusal, said on the card; any other is a 404.
        $apply->handle(Vacancy::query()->whereIn('audience', [VacancyAudience::Internal, VacancyAudience::Both])->findOrFail($vacancy), $this->person()->employeeId);

        return to_route('portal.internal-jobs.mine', $tenant);
    }

    private function render(string $tenant, InternalVacancies $page, bool $withApplications): Response
    {
        $person = $this->person();

        return Inertia::render('recruitment/portal/internal-vacancies', ['slug' => $tenant, 'company' => $person->companyName, ...$page->page($person->employeeId, $withApplications)]);
    }

    private function person(): WorkerIdentity
    {
        return $this->session->current() ?? abort(404);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Modules\Recruitment\Actions\CloseVacancy;
use App\Modules\Recruitment\Actions\CreateVacancy;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\OpenVacancy;
use App\Modules\Recruitment\Actions\PauseVacancy;
use App\Modules\Recruitment\Actions\SaveCriteria;
use App\Modules\Recruitment\Actions\SaveInterviewKit;
use App\Modules\Recruitment\Actions\SaveVacancyQuestions;
use App\Modules\Recruitment\Actions\UpdateVacancy;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Http\Requests\CloseVacancyRequest;
use App\Modules\Recruitment\Http\Requests\InterviewKitRequest;
use App\Modules\Recruitment\Http\Requests\VacancyRequest;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\JobAd;
use App\Modules\Recruitment\Support\VacanciesPage;
use App\Modules\Recruitment\Support\VacancyEditorPage;
use App\Modules\Recruitment\Support\VacancyText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The vacancies of the company: whoever sees recruitment reads the list; whoever manages vacancies writes them, with their
 * criteria, questions and team in one save, and publishes, pauses or closes them. One of another company is a 404.
 */
final readonly class VacancyController
{
    public function __construct(
        private EnsureRecruitmentDefaults $defaults,
        private SaveCriteria $criteria,
        private SaveVacancyQuestions $questions,
        private OpenVacancy $open,
        private VacancyText $text,
    ) {}

    public function index(Request $request, VacanciesPage $page): Response
    {
        Gate::authorize('view-recruitment');
        $this->defaults->handle();

        return Inertia::render('recruitment/vacancies', [
            ...$page->show($request->string('tab')->toString(), $request->string('q')->trim()->limit(100, '')->toString(), $request->string('center')->toString()),
            'canManage' => Gate::allows('manage-vacancies'),
        ]);
    }

    public function create(VacancyEditorPage $page): Response
    {
        Gate::authorize('manage-vacancies');

        return Inertia::render('recruitment/vacancy-edit', $page->show(null, $this->defaults->handle()));
    }

    public function store(VacancyRequest $request, CreateVacancy $create): RedirectResponse
    {
        $this->defaults->handle();
        $vacancy = DB::transaction(function () use ($request, $create): Vacancy {
            $vacancy = $create->handle($request->vacancy(), $this->userId($request));
            $this->saveRest($request, $vacancy);

            return $vacancy;
        });
        Inertia::flash('toast', $request->publish() ? $this->published($vacancy) : ['type' => 'success', 'message' => 'Borrador guardado.']);

        return to_route('tenant.recruitment.vacancies.edit', ['tenant' => $request->route('tenant'), 'vacancy' => $vacancy->id]);
    }

    public function edit(mixed $tenant, string $vacancy, VacancyEditorPage $page): Response
    {
        Gate::authorize('manage-vacancies');
        $setting = $this->defaults->handle();

        return Inertia::render('recruitment/vacancy-edit', $page->show(Vacancy::query()->findOrFail($vacancy), $setting));
    }

    public function update(VacancyRequest $request, mixed $tenant, string $vacancy, UpdateVacancy $update): RedirectResponse
    {
        $model = Vacancy::query()->findOrFail($vacancy);
        DB::transaction(function () use ($request, $model, $update): void {
            $update->handle($model, $request->vacancy(), $this->userId($request));
            $this->saveRest($request, $model);
        });

        if ($request->publish()) {
            Inertia::flash('toast', $this->published($model));

            return back();
        }

        return $this->done('Cambios guardados.');
    }

    public function open(mixed $tenant, string $vacancy): RedirectResponse
    {
        Gate::authorize('manage-vacancies');
        $model = Vacancy::query()->findOrFail($vacancy);
        $this->open->handle($model);
        Inertia::flash('toast', $this->published($model));

        return back();
    }

    /** «Copiar anuncio»: the text for OCC, Computrabajo or Indeed. A vacancy only for the company's own people has none. */
    public function ad(mixed $tenant, string $vacancy, JobAd $ad): JsonResponse
    {
        Gate::authorize('view-recruitment');
        $model = Vacancy::query()->where('audience', '!=', VacancyAudience::Internal)->findOrFail($vacancy);

        return new JsonResponse(['text' => $ad->text($model)]);
    }

    public function pause(mixed $tenant, string $vacancy, PauseVacancy $pause): RedirectResponse
    {
        Gate::authorize('manage-vacancies');
        $pause->handle(Vacancy::query()->findOrFail($vacancy));

        return $this->done('Publicación en pausa. El proceso sigue y puedes publicarla de nuevo.');
    }

    public function close(CloseVacancyRequest $request, mixed $tenant, string $vacancy, CloseVacancy $close): RedirectResponse
    {
        $close->handle(Vacancy::query()->findOrFail($vacancy), $request->reason(), $this->userId($request));

        return $this->done('Vacante cerrada.');
    }

    /** The kit of one of its interview stages, saved on its own: its questions point at criteria already saved. */
    public function kit(InterviewKitRequest $request, SaveInterviewKit $save): RedirectResponse
    {
        $save->handle($request->stage(), $request->questions());

        return $this->done('Kit de entrevista guardado.');
    }

    /**
     * The criteria and the questions go with the vacancy. Publishing, when asked, checks the vacancy as saved; a vacancy
     * already out (open or paused) must stay complete (R4), or nothing of the save stays.
     */
    private function saveRest(VacancyRequest $request, Vacancy $vacancy): void
    {
        $this->criteria->handle($vacancy, $request->criteria());
        $this->questions->handle($vacancy, $request->questions());
        $vacancy->refresh();

        if ($request->publish()) {
            $this->open->handle($vacancy);
        } elseif (in_array($vacancy->status, [VacancyStatus::Open, VacancyStatus::Paused], true)) {
            $this->open->ensureComplete($vacancy);
        }
    }

    /**
     * «Vacante publicada», with the warning of R5 when the last analysis flagged phrases still in it: it never blocks.
     *
     * @return array{type: string, message: string}
     */
    private function published(Vacancy $vacancy): array
    {
        $left = $this->text->unaddressed($vacancy);

        return $left === 0
            ? ['type' => 'success', 'message' => 'Vacante publicada.']
            : ['type' => 'warning', 'message' => 'Vacante publicada. Revisa el lenguaje antes de publicar: el análisis marcó '.($left === 1 ? '1 frase que sigue' : "{$left} frases que siguen").' en la vacante.'];
    }

    private function userId(Request $request): int
    {
        return $request->user()->id ?? abort(403);
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}

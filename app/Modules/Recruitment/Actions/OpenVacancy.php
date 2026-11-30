<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Jobs\NotifyJobIndex;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\Vacancy;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Publishes a draft or a paused vacancy. It needs at least one indispensable criterion (the ad, the kit and the AI read
 * them) and its salary range (R4, NMX-R-025): without them nothing changes. The first publication date stays. Google for
 * Jobs is told once it is saved.
 */
final readonly class OpenVacancy
{
    public function handle(Vacancy $vacancy): void
    {
        if (! in_array($vacancy->status, [VacancyStatus::Draft, VacancyStatus::Paused], true)) {
            throw ValidationException::withMessages(['vacancy' => 'Esta vacante ya está publicada o cerrada.']);
        }

        $this->ensureComplete($vacancy);

        $vacancy->update(['status' => VacancyStatus::Open, 'published_at' => $vacancy->published_at ?? now()]);
        NotifyJobIndex::for($vacancy, published: true);

        Log::info('recruitment.vacancy_opened', ['vacancy_id' => $vacancy->id]);
    }

    /**
     * R4, for a vacancy that is out or about to be: at least one indispensable criterion and its whole range. A save of an
     * open or paused vacancy is refused with the same errors as publishing.
     */
    public function ensureComplete(Vacancy $vacancy): void
    {
        $missing = array_filter([
            'criteria' => JobCriterion::query()->where('vacancy_id', $vacancy->id)->where('kind', CriterionKind::Required)->exists()
                ? null : 'Agrega al menos un criterio indispensable: el anuncio no sale sin él.',
            'salary_min' => $vacancy->salary_min_cents !== null && $vacancy->salary_max_cents !== null && $vacancy->salary_unit !== null
                ? null : 'Captura el rango salarial: el anuncio lo muestra, como pide la NMX-R-025.',
        ]);

        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }
    }
}

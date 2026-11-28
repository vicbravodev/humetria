<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Jobs\NotifyJobIndex;
use App\Modules\Recruitment\Models\Vacancy;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Stops taking applications on an open vacancy without closing it: its process goes on and it can open again. */
final readonly class PauseVacancy
{
    public function handle(Vacancy $vacancy): void
    {
        if ($vacancy->status !== VacancyStatus::Open) {
            throw ValidationException::withMessages(['vacancy' => 'Solo se pausa una vacante publicada.']);
        }

        $vacancy->update(['status' => VacancyStatus::Paused]);
        // Its public page answers 410 until it opens again: Google drops it now rather than on its next crawl.
        NotifyJobIndex::for($vacancy, published: false);

        Log::info('recruitment.vacancy_paused', ['vacancy_id' => $vacancy->id]);
    }
}

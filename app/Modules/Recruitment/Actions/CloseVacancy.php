<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Jobs\NotifyClosedApplications;
use App\Modules\Recruitment\Jobs\NotifyJobIndex;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Closes a vacancy for good, with its reason: the openings still open are cancelled (the filled ones stay), it goes to
 * the audit trail, and the candidates still in its process are told.
 */
final readonly class CloseVacancy
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(Vacancy $vacancy, string $reason, int $by): void
    {
        if ($vacancy->status === VacancyStatus::Closed) {
            throw ValidationException::withMessages(['vacancy' => 'Esta vacante ya está cerrada.']);
        }

        DB::transaction(function () use ($vacancy, $reason): void {
            $now = now();
            $vacancy->update(['status' => VacancyStatus::Closed, 'closed_at' => $now, 'close_reason' => $reason]);
            VacancyOpening::query()->where('vacancy_id', $vacancy->id)->where('status', 'open')->update(['status' => 'cancelled', 'closed_at' => $now]);
            $this->audit->handle('recruitment.vacancy_closed', $vacancy, ['reason' => $reason]);
        });

        NotifyJobIndex::for($vacancy, published: false);

        if (Application::query()->where('vacancy_id', $vacancy->id)->where('disposition', Disposition::Active)->exists()) {
            NotifyClosedApplications::dispatch($vacancy->tenant_id, $vacancy->id);
        }

        Log::info('recruitment.vacancy_closed', ['vacancy_id' => $vacancy->id, 'by' => $by]);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Data\VacancyData;
use App\Modules\Recruitment\Enums\VacancyOrigin;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\PipelineTemplate;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * A new vacancy of RH, as a draft: its address from its title (with the next free number when another vacancy has it), the
 * stages of the chosen pipeline (the default one when none), one row per opening and its team. Its range is only the one
 * RH sent: the editor offers the tabulator's figure, never the server. One made from an approved requisition says so: its
 * level, openings and range stay fixed in the editor.
 */
final readonly class CreateVacancy
{
    public function __construct(
        private Companies $companies,
        private SetVacancyTeam $team,
    ) {}

    public function handle(VacancyData $data, int $by, ?Requisition $from = null): Vacancy
    {
        $tenantId = $this->companies->current()->id;

        return DB::transaction(function () use ($data, $by, $tenantId, $from): Vacancy {
            $vacancy = Vacancy::query()->create([
                ...$data->columns(),
                'tenant_id' => $tenantId,
                'slug' => $this->freeSlug($data->title),
                'status' => VacancyStatus::Draft,
                'origin' => $from === null ? VacancyOrigin::Hr : VacancyOrigin::Requisition,
                'requisition_id' => $from?->id,
            ]);
            $this->copyStages($vacancy, $data->pipelineTemplateId);
            $now = now();
            VacancyOpening::query()->insert(array_map(fn (): array => [
                'id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'vacancy_id' => $vacancy->id, 'status' => 'open', 'created_at' => $now, 'updated_at' => $now,
            ], range(1, $data->openingsCount)));
            $this->team->handle($vacancy, $data->hiringManagerEmployeeId, $data->interviewerIds);

            Log::info('recruitment.vacancy_created', ['vacancy_id' => $vacancy->id, 'by' => $by]);

            return $vacancy;
        });
    }

    /**
     * Words of /empleos/{company}/… that are pages of the careers site, never a vacancy: the candidate's follow-up (Tarea 14).
     */
    public const array RESERVED_SLUGS = ['seguimiento']; // @pest-mutate-ignore: RemoveArrayItem

    /**
     * The title as an address; when another vacancy of the company has it, or it is a reserved word, the first number from 2
     * on that is free.
     */
    private function freeSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 170, '');
        $base = $base === '' ? 'vacante' : $base;
        $taken = [...self::RESERVED_SLUGS, ...Vacancy::query()->where('slug', $base)->orWhere('slug', 'like', addcslashes($base, '\\%_').'-%')->pluck('slug')->all()];
        $slug = $base;

        for ($n = 2; in_array($slug, $taken, true); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /** The vacancy keeps its own copy: changing the template later leaves it as it is. */
    private function copyStages(Vacancy $vacancy, ?string $templateId): void
    {
        $template = $templateId === null
            ? PipelineTemplate::query()->where('is_default', true)->sole()
            : PipelineTemplate::query()->findOrFail($templateId);
        $now = now();

        PipelineStage::query()->insert(PipelineStage::query()->where('pipeline_template_id', $template->id)->orderBy('position')->get()
            ->map(fn (PipelineStage $stage): array => [
                'id' => (string) Str::uuid(), 'tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'name' => $stage->name, 'type' => $stage->type->value,
                'position' => $stage->position, 'notify_candidate' => $stage->notify_candidate, 'created_at' => $now, 'updated_at' => $now,
            ])->all());
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * «Vacantes internas» in the person's portal (design §5.1): the open vacancies for the company's own people (internal or
 * both), and the ones they applied to from here with how each stands, even once it stopped taking applications. Only the
 * person's own: never anyone else who applied.
 *
 * @phpstan-type Card array{id: string, title: string, kind: string, open: bool, where: string|null, pay: string|null, description: string|null, ai: bool, applied: array{on: string, note: string}|null}
 */
final readonly class InternalVacancies
{
    private const array NOTES = [
        'active' => 'Recursos Humanos le avisará cuando avance.', // @pest-mutate-ignore: RemoveArrayItem
        'rejected' => 'Esta vez el proceso no siguió con usted.', // @pest-mutate-ignore: RemoveArrayItem
        'withdrawn' => 'Se retiró de este proceso.', // @pest-mutate-ignore: RemoveArrayItem
        'hired' => 'Lo eligieron para este puesto.', // @pest-mutate-ignore: RemoveArrayItem
        'closed' => 'La vacante se cerró y el proceso terminó.', // @pest-mutate-ignore: RemoveArrayItem
    ];

    public function __construct(private PublicVacancies $vacancies, private Companies $companies, private Roster $roster) {}

    /** @return Builder<Vacancy> */
    public static function open(): Builder
    {
        return Vacancy::query()->where('status', VacancyStatus::Open)->whereIn('audience', [VacancyAudience::Internal, VacancyAudience::Both]);
    }

    /**
     * With `$withApplications` (after a recent proof) also the person's applications and how each stands; without it only the
     * open vacancies, none marked as applied: how their applications went is theirs to see once they proved it is them.
     *
     * @return array{vacancies: LengthAwarePaginator<int, Card>, privacyNotice: string|null, mine: bool}
     */
    public function page(string $employeeId, bool $withApplications): array
    {
        $mine = self::applications($employeeId);
        $shown = $withApplications
            ? Vacancy::query()->where(fn (Builder $shown) => $shown->whereIn('id', self::open()->select('id'))->orWhereIn('id', Vacancy::query()->select('id')->whereIn('audience', [VacancyAudience::Internal, VacancyAudience::Both])->whereIn('id', (clone $mine)->select('vacancy_id'))))
            : self::open();
        $page = $shown->orderByRaw('case when status = ? then 0 else 1 end', [VacancyStatus::Open->value])->orderByRaw('published_at desc nulls last')->orderBy('id')
            ->paginate(10)->withQueryString();
        $applied = (clone $mine)->whereIn('vacancy_id', $withApplications ? $page->getCollection()->pluck('id')->all() : [])->get(['vacancy_id', 'disposition', 'applied_at'])->keyBy('vacancy_id');
        $company = $this->companies->current();
        $usesAi = RecruitmentSetting::query()->value('ai_enabled') === true;
        // Where the email would go: the roster's, and their candidate's once they have one (ApplyInternally asks both).
        $linked = Candidate::query()->where('employee_id', $employeeId)->first(['email']);
        $reachable = $this->roster->find($employeeId)?->email !== null && ($linked === null || $linked->email !== null);

        return [
            'vacancies' => $page->through(function (Vacancy $vacancy) use ($applied, $company, $usesAi, $reachable): array {
                $card = $this->vacancies->card($vacancy, $company);
                $application = $applied->get($vacancy->id);
                $open = $vacancy->status === VacancyStatus::Open;

                return [
                    'id' => $vacancy->id,
                    'title' => $vacancy->title,
                    'kind' => match (true) { // @pest-mutate-ignore: TrueToFalse
                        ! $open => 'Ya no recibe postulaciones',
                        $vacancy->audience === VacancyAudience::Internal => 'Solo interna',
                        default => 'Pública e interna',
                    },
                    'open' => $open,
                    'where' => implode(' · ', array_filter([$card->place?->name, $vacancy->work_mode?->label()])) ?: null,
                    'pay' => $card->pay(),
                    'description' => $vacancy->description,
                    // The notice of the AI is given only to whom it can reach later, by their personal link (to oppose it).
                    'ai' => $reachable && $usesAi && $vacancy->ai_enabled,
                    'applied' => $application === null ? null : [
                        'on' => $application->applied_at->setTimezone(config()->string('app.display_timezone'))->toDateString(),
                        'note' => self::NOTES[$application->disposition->value],
                    ],
                ];
            }),
            'privacyNotice' => CareersBoard::privacyNotice(),
            'mine' => $withApplications,
        ];
    }

    /** @return Builder<Application> the person's applications, never of a blocked candidate */
    private static function applications(string $employeeId): Builder
    {
        return Application::query()->where('employee_id', $employeeId)->whereIn('candidate_id', Candidate::query()->select('id')->whereNull('blocked_at'));
    }
}

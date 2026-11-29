<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Data\MemberSummary;

/**
 * Who may be on the team of a vacancy: as its hiring manager, the employees RH marked as hiring managers; as interviewers,
 * those and the members of the panel who review candidates. Both are short lists of the company.
 */
final readonly class VacancyTeam
{
    public function __construct(private Members $members, private Roster $roster) {}

    /**
     * The hiring managers who still work in the company, by name, each with their job.
     *
     * @return list<array{value: string, label: string}>
     */
    public function hiringManagers(): array
    {
        $people = $this->roster->findMany(array_values(HiringManager::query()->get()->map(fn (HiringManager $manager): string => $manager->employee_id)->all()));
        $options = [];

        foreach (array_filter($people, fn ($person): bool => $person->active) as $id => $person) {
            $options[] = ['value' => $id, 'label' => trim("{$person->name} · {$person->jobTitle}", ' ·')];
        }

        usort($options, fn (array $a, array $b): int => strcoll($a['label'], $b['label']));

        return $options;
    }

    /**
     * Who may interview: the members who review candidates, then the hiring managers of the portal.
     *
     * @return list<array{value: string, label: string, hint: string}>
     */
    public function interviewers(): array
    {
        return [
            ...array_map(fn (MemberSummary $member): array => ['value' => "user:{$member->userId}", 'label' => $member->name, 'hint' => 'Panel'], $this->members->holding('review-candidates')),
            ...array_map(fn (array $manager): array => ['value' => "employee:{$manager['value']}", 'label' => $manager['label'], 'hint' => 'Desde su portal'], $this->hiringManagers()),
        ];
    }
}

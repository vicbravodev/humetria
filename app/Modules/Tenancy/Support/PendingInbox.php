<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\PendingCounts;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The inbox of Pendientes: what every tool of the company says waits for the person, joined, the soonest due first and
 * then the oldest, a page at a time. A source counts only when the company has its module (a source of the company itself
 * or of Empleados needs none) and it applies to the person.
 * One instance per request: the menu and the page share the counts of a person, and a new request forgets them.
 */
final class PendingInbox implements PendingCounts
{
    public const int PER_SOURCE = 200; // ponytail: techo por fuente al unir; paginar cada fuente en la base si alguna lo rebasa

    public const int PER_PAGE = 25;

    /** The tool of the rows of each source: the module's key, except the two norms that name what they ask for and the company's own. */
    public const array TOOLS = [
        'vacations' => 'vacations',
        'expenses' => 'expenses',
        'attendance' => 'attendance',
        'onboarding' => 'onboarding',
        'recruitment' => 'recruitment',
        'complaints' => 'complaints',
        'nom037' => 'telework',
        'nom035' => 'screenings',
        PendingWork::COMPANY => 'channels',
        PendingWork::ORGANIZATION => 'signups',
    ];

    /** The sources every company has, whatever its modules: its own and Empleados'. */
    private const array ALWAYS_ON = [PendingWork::COMPANY, PendingWork::ORGANIZATION];

    /** @var array<string, array<string, int>> "tenant|user" => the counts of that person there */
    private array $counted = [];

    /**
     * @param  iterable<PendingWork>  $sources
     */
    public function __construct(
        #[Tag(PendingWork::TAG)] private readonly iterable $sources,
        private readonly CompanyModules $modules,
        private readonly CurrentTenant $tenant,
    ) {}

    /** Drops the counts kept, for a new request in a long-lived process. */
    public function forget(): void
    {
        $this->counted = [];
    }

    /** Whether some source of the company or of a module it has applies to the person. */
    public function applies(User $user): bool
    {
        return $this->sourcesFor($user, null) !== [];
    }

    /**
     * @return array<string, int> tool => count, only of the sources that apply and whose module the company has
     */
    public function counts(User $user): array
    {
        return $this->counted[$this->tenant->id().'|'.$user->id] ??= $this->count($user);
    }

    /**
     * @return array{count: int}|null how many things wait in all, for the menu; null when no source applies to the person
     */
    public function menuCount(User $user): ?array
    {
        $counts = $this->counts($user);

        return $counts === [] ? null : ['count' => array_sum($counts)];
    }

    /**
     * @return array<string, int>
     */
    private function count(User $user): array
    {
        $counts = [];

        foreach ($this->sourcesFor($user, null) as $source) {
            $tool = self::toolOf($source);
            $counts[$tool] = ($counts[$tool] ?? 0) + $source->count($user);
        }

        return $counts;
    }

    /**
     * @return LengthAwarePaginator<int, PendingItem>
     */
    public function page(User $user, ?string $tool, int $page): LengthAwarePaginator
    {
        $items = [];

        foreach ($this->sourcesFor($user, $tool) as $source) {
            array_push($items, ...$source->items($user, self::PER_SOURCE));
        }

        usort($items, self::soonestFirst(...));

        return new LengthAwarePaginator(
            array_slice($items, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            count($items),
            self::PER_PAGE,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath()],
        );
    }

    /**
     * @return list<PendingWork>
     */
    private function sourcesFor(User $user, ?string $tool): array
    {
        $tenantId = $this->tenant->id();
        $sources = [];

        foreach ($this->sources as $source) {
            if (($tool === null || self::toolOf($source) === $tool) && (in_array($source->module(), self::ALWAYS_ON, true) || $this->modules->enabled($tenantId, $source->module())) && $source->appliesTo($user)) {
                $sources[] = $source;
            }
        }

        return $sources;
    }

    private static function toolOf(PendingWork $source): string
    {
        return self::TOOLS[$source->module()] ?? $source->module();
    }

    /** What is due goes first, the soonest first; then what has no due day; each tie, the oldest first. */
    private static function soonestFirst(PendingItem $a, PendingItem $b): int
    {
        return [$a->dueOn === null, $a->dueOn, $a->since] <=> [$b->dueOn === null, $b->dueOn, $b->since];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers\Api;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerDays;
use App\Modules\WorkerAccess\Data\WorkerDay;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;
use App\Modules\WorkerAccess\Support\AppCompany;
use App\Modules\WorkerAccess\Support\AppPerson;
use App\Modules\WorkerAccess\Support\AppSession;
use App\Modules\WorkerAccess\Support\WorkerSections;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The start of the app: the same day and the same tools as the person's start on the web, as data (contract §4). */
final readonly class HomeController
{
    public function __construct(private Companies $companies, private WorkerSections $sections, private WorkerDays $days) {}

    public function __invoke(Request $request): JsonResponse
    {
        $identity = AppSession::of($request)->identity;
        $day = $this->days->of($identity);

        return response()->json([
            // The server's clock: the app counts the hours of the day with it, not with the phone's.
            'now' => CarbonImmutable::now()->toIso8601ZuluString(),
            'company' => AppCompany::of($this->companies->current()),
            'person' => AppPerson::of($identity->personName),
            'day' => $day === null ? null : self::day($day),
            'sections' => array_map(self::section(...), $this->sections->for($identity)),
        ]);
    }

    /** @return array<string, mixed> */
    private static function day(WorkerDay $day): array
    {
        return [
            'center' => $day->center,
            'timezone' => $day->timezone,
            'schedule' => $day->schedule,
            'marks' => array_map(fn (array $mark): array => [...$mark, 'at' => CarbonImmutable::createFromTimestampMsUTC($mark['at'])->toIso8601ZuluString()], $day->marks),
            'next' => $day->next,
        ];
    }

    /**
     * @return array<string, mixed> a tool on the web goes with its address; one the app has a screen for, by its key alone;
     *                              the detail of what waits in it only where the tool gives one
     */
    private static function section(WorkerSectionLink $link): array
    {
        return [
            'key' => $link->key,
            'label' => $link->label,
            'description' => $link->description,
            'pending' => $link->pending ?? 0,
            'externalUrl' => $link->external ? $link->href : null,
            ...($link->detail === null ? [] : ['detail' => $link->detail]),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The work centers a new signup link may be for, by what was typed: in use and with no live link, a few at a time, by name.
 */
final class SignupLinkCenterOptionsController extends Controller
{
    public const int LIMIT = 20;

    /**
     * @return list<array{value: string, label: string}>
     */
    public function __invoke(Request $request, WorkCenters $workCenters): array
    {
        Gate::authorize('manage-organization');

        $taken = SignupLink::query()->whereNull('closed_at')->pluck('work_center_id')->flip()->all();
        // Asked for as many more as may be taken, so the free ones still fill the list.
        $found = $workCenters->search($request->string('q')->trim()->limit(100, '')->toString(), self::LIMIT + count($taken));
        $free = array_filter($found, fn (WorkCenterSummary $center): bool => ! isset($taken[$center->id]));

        return array_map(fn (WorkCenterSummary $center): array => ['value' => $center->id, 'label' => $center->name], array_slice($free, 0, self::LIMIT));
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\ViewMarkLocation;
use App\Modules\Attendance\Http\Requests\MarkLocationRequest;
use Illuminate\Http\JsonResponse;

/** The point of one mark for the map of RH's page of a person: owner and hr only, each look to the audit trail; never cached. */
final readonly class MarkLocationController
{
    public function __invoke(MarkLocationRequest $request, mixed $tenant, string $mark, ViewMarkLocation $view): JsonResponse
    {
        return response()->json($view->handle($mark))->header('Cache-Control', 'no-store, private');
    }
}

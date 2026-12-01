<?php

declare(strict_types=1);

namespace App\Modules\Operations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Operations\Support\HealthReport;
use Illuminate\Http\JsonResponse;

/**
 * For an outside monitor (Cloudflare, Better Stack…), without an account: whether Horizon processes the queues, the scheduler
 * beats and Postgres answers. 200 when they all do, 503 otherwise, so the monitor reads only the status code. States only: never a
 * queue's name or length, a job, a company or a person. `/up` stays the containers' healthcheck: horizon and scheduler wait on
 * `web`, so they must not depend on it.
 */
final class HealthCheckController extends Controller
{
    public function __invoke(HealthReport $report): JsonResponse
    {
        return $report->respond();
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Operations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Operations\Contracts\SchedulerHeartbeat;
use App\Modules\Operations\Support\QueueWorkload;
use Illuminate\Http\JsonResponse;

/**
 * For an outside monitor (Cloudflare, Better Stack…), without an account: whether Horizon processes the queues and the scheduler
 * beats. 200 when both do, 503 otherwise, so the monitor reads only the status code. States only: never a queue's name or
 * length, a job, a company or a person. `/up` stays the containers' healthcheck: horizon and scheduler wait on `web`, so they
 * must not depend on it.
 */
final class HealthCheckController extends Controller
{
    public function __invoke(QueueWorkload $queues, SchedulerHeartbeat $heartbeat): JsonResponse
    {
        $queue = $queues->handle()['status'];
        $late = $heartbeat->isLate();
        $healthy = $queue === 'running' && ! $late;

        return response()->json([
            'status' => $healthy ? 'ok' : 'failing',
            'queues' => $queue,
            'scheduler' => $late ? 'late' : 'on_time',
        ], $healthy ? 200 : 503, ['Cache-Control' => 'no-store']);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Operations\Support;

use App\Modules\Operations\Contracts\SchedulerHeartbeat;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What an outside monitor reads: 200 when Horizon processes, the scheduler beats and Postgres answers, 503 otherwise. Each state
 * is read apart, so one that fails never hides the others. The database is named only when it does not answer.
 */
final readonly class HealthReport
{
    public function __construct(private QueueWorkload $queues, private SchedulerHeartbeat $heartbeat) {}

    /** @param  bool  $failing  something else already failed: never a 200, whatever the states say */
    public function respond(bool $failing = false): JsonResponse
    {
        $queue = $this->queues->handle()['status'];
        $scheduler = $this->scheduler();
        $database = $this->databaseAnswers();
        $healthy = ! $failing && $database && $queue === 'running' && $scheduler === 'on_time';

        return response()->json([
            'status' => $healthy ? 'ok' : 'failing',
            'queues' => $queue,
            'scheduler' => $scheduler,
            ...($database ? [] : ['database' => 'unreachable']),
        ], $healthy ? 200 : 503, ['Cache-Control' => 'no-store']);
    }

    /** @return 'on_time'|'late'|'unreachable' the last when the cache that keeps the beat does not answer. */
    private function scheduler(): string
    {
        try {
            return $this->heartbeat->isLate() ? 'late' : 'on_time';
        } catch (Throwable $exception) {
            Log::warning('operations.heartbeat_unreachable', ['exception' => $exception::class]);

            return 'unreachable';
        }
    }

    private function databaseAnswers(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (Throwable $exception) {
            Log::warning('operations.database_unreachable', ['exception' => $exception::class]);

            return false;
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Actions\SendAppPush;
use App\Modules\Notifications\Enums\PushKind;
use App\Modules\Notifications\Exceptions\PushRateLimited;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The notice to the installed app of one phone, as DeliverPush is to the web's: on the `default` queue, after the commit of
 * whatever said it, one job per phone. Only ids and the kind travel in the queue.
 */
final class DeliverAppPush implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: IncrementInteger,DecrementInteger

    /** @var list<int> */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: IncrementInteger,DecrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $tokenId, public readonly PushKind $kind) {}

    public function handle(Companies $companies, SendAppPush $send): void
    {
        if ($companies->enter($this->tenantId)->blocked) {
            return;
        }

        try {
            $send->handle($this->tokenId, $this->kind);
        } catch (PushRateLimited $limited) {
            $this->release($limited->retryAfter);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('push.failed', ['token_id' => $this->tokenId, 'reason' => 'exhausted']);
    }
}

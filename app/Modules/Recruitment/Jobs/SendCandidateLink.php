<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Notifications\CandidateLink;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Sends a candidate who asked for it a new personal link. The link is issued when it runs, so no token waits in the queue;
 * a retry issues another and voids the one before.
 */
final class SendCandidateLink implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $candidateId) {}

    public function handle(Companies $companies, CandidateLinks $links): void
    {
        $company = $companies->enter($this->tenantId);
        $candidate = Candidate::query()->whereNull('blocked_at')->whereNotNull('email')->find($this->candidateId);

        if ($candidate === null) {
            return;
        }

        Notification::route('mail', $candidate->email)->notify(new CandidateLink($company, $links->issue($candidate)));
    }
}

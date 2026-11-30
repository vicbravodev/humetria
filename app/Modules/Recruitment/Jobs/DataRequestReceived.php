<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Notifications\DataRequestReceived as DataRequestReceivedMail;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Members;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/** Tells everyone who attends the privacy of candidates that an ARCO request arrived, with its due day. Read again when it runs. */
final class DataRequestReceived implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $dataRequestId) {}

    public function handle(Companies $companies, Members $members): void
    {
        $company = $companies->enter($this->tenantId);
        $request = DataRequest::query()->find($this->dataRequestId);

        if ($request === null || $request->status !== 'open') {
            return;
        }

        $mail = new DataRequestReceivedMail($company, $request->due_on, route('tenant.recruitment.privacy.index', $company->slug), $request->type);

        foreach ($members->holding('manage-candidate-privacy') as $member) {
            Notification::route('mail', $member->email)->notify($mail);
        }
    }
}

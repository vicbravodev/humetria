<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Enums\DataRequestType;
use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Notifications\DataRequestAnswered;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Recruitment\Support\DataDownloadLinks;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tells the candidate their ARCO request was answered, in the company's words; to a request for access with the link to
 * download the copy of their data (R27), issued when it runs (a retry issues another and voids the one before). Even to
 * someone blocked meanwhile: the answer is owed. Once sent the request is fulfilled; without an email, or when it never
 * leaves, it stays owed and «Privacidad» shows it, for RH to send it again or record a delivery by other means.
 */
final class SendDataRequestAnswer implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $dataRequestId) {}

    public function handle(Companies $companies, DataDownloadLinks $links): void
    {
        $company = $companies->enter($this->tenantId);
        $request = DataRequest::query()->where('status', 'answered')->find($this->dataRequestId);
        $candidate = $request === null ? null : Candidate::query()->whereNotNull('email')->find($request->candidate_id);

        if ($request === null || $candidate === null) {
            return;
        }

        Notification::route('mail', $candidate->email)->notify(new DataRequestAnswered(
            $company, CandidateEmail::template(EmailTemplate::DataRequestAnswered), ['candidato' => $candidate->name, 'vacante' => '', 'empresa' => $company->tradeName],
            $request->type === DataRequestType::Access ? $links->issue($request) : null,
            $request->outcome,
        ));
        // The answer reached the person: the request is fulfilled (R28).
        DataRequest::query()->whereKey($request->id)->update(['delivered_at' => CarbonImmutable::now(), 'delivery_failed_at' => null]);
    }

    /** Every try failed: the answer did not reach the person, and «Privacidad» says so until RH sends it again. */
    public function failed(Throwable $failure): void
    {
        Context::scope(function (): void {
            resolve(Companies::class)->enter($this->tenantId);
            DataRequest::query()->whereKey($this->dataRequestId)->update(['delivery_failed_at' => CarbonImmutable::now()]);
        });

        Log::warning('recruitment.data_request_answer_failed', ['data_request_id' => $this->dataRequestId]);
    }
}

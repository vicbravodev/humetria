<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Enums\DataRequestType;
use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Notifications\DataRequestAnswered;
use App\Modules\Recruitment\Support\CandidateArchive;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the candidate their ARCO request was answered, in the company's words; to a request for access it attaches the copy
 * of their data, built when it runs. Even to someone blocked meanwhile: the answer is owed. Nothing without an email.
 */
final class SendDataRequestAnswer implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3;

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300];

    public function __construct(public readonly string $tenantId, public readonly string $dataRequestId) {}

    public function handle(Companies $companies, CandidateArchive $archive): void
    {
        $company = $companies->enter($this->tenantId);
        $request = DataRequest::query()->where('status', 'answered')->find($this->dataRequestId);
        $candidate = $request === null ? null : Candidate::query()->whereNotNull('email')->find($request->candidate_id);

        if ($request === null || $candidate === null) {
            return;
        }

        // ponytail: the whole copy rides in the email; several CVs of 10 MB may pass a provider's limit (a download link then).
        $zip = $request->type === DataRequestType::Access ? $archive->build($candidate)['bytes'] : null;

        Notification::route('mail', $candidate->email)->notify(new DataRequestAnswered(
            $company, CandidateEmail::template(EmailTemplate::DataRequestAnswered), ['candidato' => $candidate->name, 'vacante' => '', 'empresa' => $company->tradeName], $zip,
        ));
    }
}

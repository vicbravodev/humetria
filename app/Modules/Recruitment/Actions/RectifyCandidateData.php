<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\DataRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * «Corregir datos» (C-09, rectification): RH writes the name and the phone the person asked to correct, and the request is
 * answered with the company's email. The bitácora and the log name the fields that changed, never a value; the email is not
 * among them (it is the key of the person's link). A new phone takes back the consent to WhatsApp given for the old one.
 * Of two at once, the second changes nothing.
 */
final readonly class RectifyCandidateData
{
    public function __construct(private AnswerDataRequest $answer, private RecordAudit $audit) {}

    public function handle(DataRequest $request, string $name, ?string $mobile, int $by): void
    {
        DB::transaction(function () use ($request, $name, $mobile, $by): void {
            if (! $this->answer->handle($request, $by)) {
                return;
            }

            $candidate = Candidate::query()->lockForUpdate()->findOrFail($request->candidate_id);
            $candidate->fill(['name' => $name, 'mobile' => $mobile]);
            $fields = array_values(array_intersect(['name', 'mobile'], array_keys($candidate->getDirty())));
            $candidate->save();

            // The consent to WhatsApp was for the old number: the new one waits for the person to accept it.
            if (in_array('mobile', $fields, true)) {
                CandidateConsent::query()->where('candidate_id', $candidate->id)->where('purpose', ConsentPurpose::WhatsApp)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            }
            DataRequest::query()->whereKey($request->id)->update(['outcome' => 'rectified']);

            $this->audit->handle('recruitment.candidate_rectified', $candidate, ['data_request_id' => $request->id, 'fields' => $fields]);
            Log::info('recruitment.candidate_rectified', ['candidate_id' => $candidate->id, 'data_request_id' => $request->id, 'fields' => $fields]);
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Data\SignupData;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Organization\Support\SignupDuplicates;
use App\Modules\Organization\Support\SignupNotice;
use Illuminate\Support\Facades\Log;

final readonly class SubmitSignupRequest
{
    public function __construct(private SignupDuplicates $duplicates) {}

    /**
     * Keeps what a person sent from an open link as a request that waits for RH, in the link's company and center, with
     * the version of the notice they accepted and what it may repeat, found once now. Nothing of an employee is touched
     * and no request is overwritten: RH decides. The log names ids only, whatever the request repeats.
     */
    public function handle(SignupLink $link, SignupData $data): SignupRequest
    {
        $duplicate = $this->duplicates->find($data->name, $link->work_center_id, $data->email, $data->mobile);

        $request = SignupRequest::query()->create([
            'tenant_id' => $link->tenant_id,
            'signup_link_id' => $link->id,
            'work_center_id' => $link->work_center_id,
            'name' => $data->name,
            'gender' => $data->gender,
            'email' => $data->email,
            'mobile' => $data->mobile,
            'job_title' => $data->jobTitle,
            'status' => SignupRequestStatus::Pending,
            'duplicate_match' => $duplicate->match,
            'matched_employee_id' => $duplicate->employeeId,
            'notice_version' => SignupNotice::VERSION,
        ]);

        Log::info('signup_request.received', ['signup_request_id' => $request->id, 'signup_link_id' => $link->id]);

        return $request;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Actions\RecordAudit;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Data\MemberSummary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Shares a survey with a member of its company who can view surveys: they see it and, with manage-surveys, manage it.
 * Sharing it again changes nothing; each new share goes to the audit trail, in the same transaction. The log names the
 * member as member_user_id (user_id is who acts); the audit trail, as user_id, which its console shows as the person.
 */
final readonly class ShareSurvey
{
    public function __construct(private Members $members, private RecordAudit $recordAudit) {}

    /**
     * @throws ValidationException when the person is not of the company or cannot view surveys
     */
    public function handle(Survey $survey, int $userId): void
    {
        $viewers = array_map(fn (MemberSummary $member): int => $member->userId, $this->members->holding('view-surveys'));
        if (! in_array($userId, $viewers, true)) {
            throw ValidationException::withMessages(['user_id' => 'Solo puedes compartirla con alguien de la empresa que pueda ver encuestas.']);
        }

        DB::transaction(function () use ($survey, $userId): void {
            $share = $survey->shares()->firstOrCreate(['user_id' => $userId], ['tenant_id' => $survey->tenant_id]);
            if ($share->wasRecentlyCreated) {
                Log::info('surveys.shared', ['survey_id' => $survey->id, 'member_user_id' => $userId]);
                $this->recordAudit->handle('surveys.shared', $survey, ['user_id' => $userId]);
            }
        });
    }
}

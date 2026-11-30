<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Actions\RecordAudit;
use App\Modules\Surveys\Models\Survey;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Stops sharing a survey with a member: from then on they see it only if they made it or see every one. To the audit trail, in the same transaction. */
final readonly class UnshareSurvey
{
    public function __construct(private RecordAudit $recordAudit) {}

    /**
     * @throws ModelNotFoundException when it is not shared with them (a 404)
     */
    public function handle(Survey $survey, int $userId): void
    {
        DB::transaction(function () use ($survey, $userId): void {
            $survey->shares()->where('user_id', $userId)->firstOrFail()->delete();

            Log::info('surveys.unshared', ['survey_id' => $survey->id, 'member_user_id' => $userId]);
            $this->recordAudit->handle('surveys.unshared', $survey, ['user_id' => $userId]);
        });
    }
}

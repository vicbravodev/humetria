<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Actions\RecordAudit;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Closes a launched application for good: no link of it works from now on, and the invitations nobody answered are cancelled,
 * so nothing still queued goes out, and marked as cancelled by the close: those people still count as invited. `$automatic` when its last day ended, not a person. The lock waits for the answers being
 * taken. It never opens again.
 */
final readonly class CloseApplication
{
    public const string ALREADY_CLOSED = 'Esta aplicación ya está cerrada.';

    public const string NOT_LAUNCHED = 'Solo se cierra una aplicación lanzada.';

    public function __construct(private RecordAudit $recordAudit) {}

    /**
     * @throws ValidationException when it is a draft or already closed
     */
    public function handle(Application $application, bool $automatic = false): void
    {
        DB::transaction(function () use ($application, $automatic): void {
            $locked = Application::query()->lockForUpdate()->findOrFail($application->id);
            if (! in_array($locked->status, [ApplicationStatus::Scheduled, ApplicationStatus::Open], true)) {
                throw ValidationException::withMessages(['status' => $locked->status === ApplicationStatus::Closed ? self::ALREADY_CLOSED : self::NOT_LAUNCHED]);
            }

            $locked->update(['status' => ApplicationStatus::Closed]);
            $cancelled = Invitation::query()->where('application_id', $locked->id)->where('answered', false)->where('cancelled', false)->update(['cancelled' => true, 'cancelled_by_close' => true]);

            Log::info('surveys.application_closed', ['survey_id' => $locked->survey_id, 'application_id' => $locked->id, 'automatic' => $automatic, 'cancelled_invitations' => $cancelled]);
            $this->recordAudit->handle('surveys.application_closed', $locked, ['survey_id' => $locked->survey_id, 'automatic' => $automatic]);
        });
    }
}

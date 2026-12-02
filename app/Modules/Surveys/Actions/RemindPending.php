<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMessage;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Support\SurveyClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Sends the link again to whoever of an open application by roster has not answered and was not cancelled: the same link, as
 * the invitation went (WhatsApp only to whoever it reached there), so nobody halfway through loses theirs. It is manual, at
 * most once a day in Mexico: the survey never reminds by itself.
 */
final readonly class RemindPending
{
    public const string ALREADY_TODAY = 'Ya se recordó hoy. Puedes volver a recordar mañana.';

    public const string NOT_OPEN = 'Solo se recuerda una aplicación abierta.';

    public const string NOT_ROSTER = 'Solo se recuerda una aplicación por plantilla.';

    public function __construct(private QueueInvitations $queueInvitations) {}

    /**
     * @return int how many links were queued.
     *
     * @throws ValidationException when it is not open, not by roster, or was already reminded today
     */
    public function handle(Application $application): int
    {
        return DB::transaction(function () use ($application): int {
            $locked = Application::query()->lockForUpdate()->findOrFail($application->id);
            $today = SurveyClock::today();
            $problem = match (true) { // @pest-mutate-ignore: TrueToFalse
                $locked->entry !== EntryChannel::Roster => self::NOT_ROSTER,
                $locked->status !== ApplicationStatus::Open || SurveyClock::hasClosed($locked->closes_on) => self::NOT_OPEN,
                $locked->reminded_on !== null && $locked->reminded_on->equalTo($today) => self::ALREADY_TODAY,
                default => null,
            };
            if ($problem !== null) {
                throw ValidationException::withMessages(['application' => $problem]);
            }

            $pending = Invitation::query()->where('application_id', $locked->id)->where('answered', false)->where('cancelled', false)->count();
            $queued = $this->queueInvitations->handle($locked, message: SurveyMessage::Reminder);
            // A reminder that reached nobody does not spend the day.
            if ($queued > 0) {
                $locked->update(['reminded_on' => $today]);
            }

            Log::info('surveys.reminded', ['application_id' => $locked->id, 'pending' => $pending, 'queued' => $queued]);

            return $queued;
        });
    }
}

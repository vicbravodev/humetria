<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\SurveyMessage;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Support\SurveyClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Moves the last day of an application that is open or waiting to open further ahead: never back, and never for one that
 * closed, which does not open again. One whose last day already ended in Mexico counts as closed, even before the hourly
 * close reached it. An open one tells whoever was invited and has not answered, with the same link.
 */
final readonly class ExtendApplication
{
    public const string NOT_RUNNING = 'Solo se extiende una aplicación abierta o programada.';

    public const string NOT_LATER = 'La nueva fecha de cierre tiene que ser posterior a la actual.';

    public function __construct(private QueueInvitations $queueInvitations) {}

    /**
     * @throws ValidationException when it is not running or the day is not later
     */
    public function handle(Application $application, CarbonImmutable $closesOn): void
    {
        DB::transaction(function () use ($application, $closesOn): void {
            $locked = Application::query()->lockForUpdate()->findOrFail($application->id);
            $running = in_array($locked->status, [ApplicationStatus::Scheduled, ApplicationStatus::Open], true) && ! SurveyClock::hasClosed($locked->closes_on);
            if (! $running) {
                throw ValidationException::withMessages(['status' => self::NOT_RUNNING]);
            }
            if (! $closesOn->greaterThan($locked->closes_on)) {
                throw ValidationException::withMessages(['closes_on' => self::NOT_LATER]);
            }

            $from = $locked->closes_on->toDateString();
            $locked->update(['closes_on' => $closesOn->toDateString()]);
            Log::info('surveys.application_extended', ['survey_id' => $locked->survey_id, 'application_id' => $locked->id, 'from' => $from, 'to' => $closesOn->toDateString()]);

            // Who already holds a link hears of the new day; one still waiting to open sent nobody anything. What does not fit the
            // quota is left failed rather than undo the extension. The messages leave once this commits.
            if ($locked->status === ApplicationStatus::Open) {
                $this->queueInvitations->handle($locked, mustFit: false, message: SurveyMessage::Extended);
            }
        });
    }
}

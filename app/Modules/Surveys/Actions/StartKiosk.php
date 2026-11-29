<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Actions\RecordAudit;
use App\Models\User;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\AnswerGate;
use App\Modules\Surveys\Support\Kiosk\KioskPass;
use App\Modules\Surveys\Support\SurveyAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Opens an application in modo tableta: only one by open link that takes answers now (AnswerGate: the module, its entry, its
 * days in Mexico), by whoever manages its survey. Returns the pass the tablet keeps; signing the person out of the panel on
 * that device is the controller's. While someone impersonates, its request refuses it first (StartKioskRequest).
 */
final readonly class StartKiosk
{
    public const string NOT_AVAILABLE = 'Solo una aplicación por enlace abierto que ya toma respuestas se abre en modo tableta.';

    public function __construct(private SurveyAccess $access, private AnswerGate $gate, private RecordAudit $recordAudit) {}

    /**
     * @throws AuthorizationException when `$user` does not manage its survey
     * @throws ValidationException when it takes no answers by open link now
     */
    public function handle(Application $application, User $user): KioskPass
    {
        if (! $this->access->canManage($user, Survey::query()->findOrFail($application->survey_id))) {
            throw new AuthorizationException;
        }
        if ($this->gate->reason($application, null) !== null) {
            throw ValidationException::withMessages(['kiosk' => self::NOT_AVAILABLE]);
        }

        Log::info('surveys.kiosk_started', ['survey_id' => $application->survey_id, 'application_id' => $application->id]);
        $this->recordAudit->handle('surveys.kiosk_started', $application, ['survey_id' => $application->survey_id]);

        return new KioskPass($application->tenant_id, $application->id);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Requests;

use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\PortalOnboarding;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Illuminate\Foundation\Http\FormRequest;

/**
 * «Guardar mis datos» of «Mi ingreso» from the app (contract docs/api/jornada.md §5.2), with the fields of the portal's. Only the
 * person of the app's session with a file in progress sends it; anyone else gets a 404 before anything sent is read.
 */
final class AppDataRequest extends FormRequest
{
    use OnboardingDataFields;

    private ?OnboardingFile $onboardingFile = null;

    public function authorize(WorkerApp $app): bool
    {
        $this->onboardingFile = PortalOnboarding::openFile(($app->current() ?? abort(404))->employeeId) ?? abort(404);

        return true;
    }

    public function onboardingFile(): OnboardingFile
    {
        return $this->onboardingFile ?? abort(404);
    }
}

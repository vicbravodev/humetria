<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Requests;

use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\PortalOnboarding;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use Illuminate\Foundation\Http\FormRequest;

/**
 * «Guardar mis datos» of «Mi ingreso»: the person's CURP, RFC and NSS, whether the gender of their CURP is right (asked by
 * SaveIdentityData once the CURP is well formed), the art. 25 fr. I data and their beneficiaries, whose shares add up to 100. Only someone with a
 * file in progress sends it; anyone else gets a 404 before anything sent is read.
 */
final class PortalDataRequest extends FormRequest
{
    use OnboardingDataFields;

    private ?OnboardingFile $onboardingFile = null;

    public function authorize(WorkerSession $session): bool
    {
        $this->onboardingFile = PortalOnboarding::openFile(($session->current() ?? abort(404))->employeeId) ?? abort(404);

        return true;
    }

    public function onboardingFile(): OnboardingFile
    {
        return $this->onboardingFile ?? abort(404);
    }
}

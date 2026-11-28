<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Requests;

use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\PortalOnboarding;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use Illuminate\Foundation\Http\FormRequest;

/**
 * «Firmar acuse con mi llave»: the SHA-256 of the contract the person reads, to ask for a challenge over it, and then the
 * signature of their key with that same SHA-256. Only the person of the session, with a file in progress, sends it; anyone
 * else gets a 404 before anything sent is read.
 */
final class ContractAcknowledgementRequest extends FormRequest
{
    private ?OnboardingFile $onboardingFile = null;

    private ?string $employeeId = null;

    public function authorize(WorkerSession $session): bool
    {
        $this->employeeId = ($session->current() ?? abort(404))->employeeId;
        $this->onboardingFile = PortalOnboarding::openFile($this->employeeId) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'credential' => [$this->route()?->getName() === 'portal.onboarding.contract.options' ? 'prohibited' : 'required', 'array'],
            'sha256' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'],
        ];
    }

    public function onboardingFile(): OnboardingFile
    {
        return $this->onboardingFile ?? abort(404);
    }

    /** The person of the session. */
    public function employeeId(): string
    {
        return $this->employeeId ?? abort(404);
    }

    /**
     * @return array<mixed>
     */
    public function credential(): array
    {
        return $this->array('credential');
    }

    public function read(): string
    {
        return $this->string('sha256')->toString();
    }
}

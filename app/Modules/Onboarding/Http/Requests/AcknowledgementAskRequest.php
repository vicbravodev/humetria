<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Requests;

use App\Modules\Onboarding\Models\OnboardingFile;
use Illuminate\Foundation\Http\FormRequest;

/**
 * «Pedir el acuse en su portal»: whoever reviews the documents; a file of another company is a 404.
 */
final class AcknowledgementAskRequest extends FormRequest
{
    private ?OnboardingFile $file = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('review-onboarding-documents') !== true) {
            return false;
        }

        $file = $this->route('file');
        $this->file = (is_string($file) ? OnboardingFile::query()->find($file) : null) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function onboardingFile(): OnboardingFile
    {
        return $this->file ?? abort(404);
    }
}

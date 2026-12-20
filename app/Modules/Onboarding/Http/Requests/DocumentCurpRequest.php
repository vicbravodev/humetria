<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Requests;

use App\Modules\Onboarding\Models\OnboardingDocument;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Saving the CURP read from a document as the person's: whoever reviews the documents. A document of another company is a 404.
 */
final class DocumentCurpRequest extends FormRequest
{
    private ?OnboardingDocument $document = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('review-onboarding-documents') !== true) {
            return false;
        }

        $document = $this->route('document');
        $this->document = (is_string($document) ? OnboardingDocument::query()->find($document) : null) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function document(): OnboardingDocument
    {
        return $this->document ?? abort(404);
    }
}

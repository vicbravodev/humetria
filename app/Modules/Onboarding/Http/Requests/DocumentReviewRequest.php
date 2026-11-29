<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Requests;

use App\Modules\Onboarding\Enums\RejectionReason;
use App\Modules\Onboarding\Models\OnboardingDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Accepting a document, or rejecting it with its reason and, if RH wants, what to correct: whoever reviews the documents.
 * A document of another company is a 404.
 */
final class DocumentReviewRequest extends FormRequest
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
        return $this->rejecting() ? [
            'reason' => ['required', Rule::enum(RejectionReason::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ] : [];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['reason.required' => 'Elige por qué lo rechazas.', 'reason.enum' => 'Elige por qué lo rechazas.'];
    }

    public function document(): OnboardingDocument
    {
        return $this->document ?? abort(404);
    }

    public function rejection(): ?RejectionReason
    {
        return $this->rejecting() ? $this->enum('reason', RejectionReason::class) : null;
    }

    public function note(): ?string
    {
        $note = $this->string('note')->trim()->toString();

        return $note === '' ? null : $note;
    }

    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }

    private function rejecting(): bool
    {
        return $this->route()?->getName() === 'tenant.onboarding.documents.reject';
    }
}

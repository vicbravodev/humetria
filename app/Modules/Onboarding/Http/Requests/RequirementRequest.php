<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Requests;

use App\Modules\Onboarding\Models\DocumentRequirement;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A document of the catalog: its name, whether it is required and, when it is changed, whether it is still asked for.
 * SaveRequirement refuses a repeated one and what the law forbids asking. One of another company is a 404.
 */
final class RequirementRequest extends FormRequest
{
    private ?DocumentRequirement $requirement = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('manage-onboarding-settings') !== true) {
            return false;
        }

        $requirement = $this->route('requirement');

        if ($requirement !== null) {
            $this->requirement = (is_string($requirement) ? DocumentRequirement::query()->find($requirement) : null) ?? abort(404);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'required' => ['required', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    public function requirement(): ?DocumentRequirement
    {
        return $this->requirement;
    }

    public function name(): string
    {
        return $this->string('name')->toString();
    }

    public function isRequired(): bool
    {
        return $this->boolean('required');
    }

    public function active(): bool
    {
        return $this->boolean('active', true);
    }

    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}

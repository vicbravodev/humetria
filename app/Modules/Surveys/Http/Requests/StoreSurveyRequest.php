<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Support\Templates\HumetriaTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A new survey: its name, its mode and, optionally, the template of Humetria it starts from. */
final class StoreSurveyRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Whoever cannot view surveys would make one they could never open.
        return $this->user()?->can('view-surveys') === true && $this->user()->can('manage-surveys');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'mode' => ['required', 'string', Rule::enum(SurveyMode::class)],
            'template' => ['nullable', 'string', Rule::in(array_keys(HumetriaTemplates::all()))],
        ];
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
    }

    public function mode(): SurveyMode
    {
        return SurveyMode::from($this->string('mode')->toString());
    }

    public function template(): ?string
    {
        return $this->filled('template') ? $this->string('template')->toString() : null;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use App\Models\User;
use App\Modules\Surveys\Enums\CutAttribute;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\SurveyAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What reads the results of one survey (the {survey} of the route): for whoever sees it; any other survey, of this company
 * or another, is a 404. The cut of an application, the field and value of a sum, the question of the texts and a search.
 */
final class ReadSurveyRequest extends FormRequest
{
    private ?Survey $seen = null;

    public function authorize(SurveyAccess $access): bool
    {
        $user = $this->user();
        $id = $this->route('survey');
        if (! $user instanceof User || ! is_string($id)) {
            return false;
        }
        $this->seen = $access->visible($user)->findOrFail($id);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'cut' => ['nullable', Rule::enum(CutAttribute::class)],
            'field' => ['nullable', 'string', 'regex:/^f_[a-z0-9]{8}$/'],
            'value' => ['nullable', 'string', 'max:200'],
            'question' => ['nullable', 'string', 'regex:/^q_[a-z0-9]{8}$/'],
            'q' => ['nullable', 'string', 'max:120'],
            'show' => ['nullable', 'in:answered,pending'],
        ];
    }

    public function survey(): Survey
    {
        return $this->seen ?? abort(404);
    }

    public function cut(): ?CutAttribute
    {
        return CutAttribute::tryFrom($this->string('cut')->toString());
    }

    public function search(): string
    {
        return $this->string('q')->trim()->toString();
    }
}

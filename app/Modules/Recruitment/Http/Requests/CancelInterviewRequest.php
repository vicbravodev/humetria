<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Models\Interview;
use Illuminate\Foundation\Http\FormRequest;

/**
 * «Cancelar entrevista»: reviewing candidates, as moving it; an interview of another company is a 404.
 */
final class CancelInterviewRequest extends FormRequest
{
    private ?Interview $interview = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('review-candidates') !== true) {
            return false;
        }

        $id = $this->route('interview');
        $this->interview = (is_string($id) ? Interview::query()->whereKey($id)->first() : null) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function interview(): Interview
    {
        return $this->interview ?? abort(404);
    }
}

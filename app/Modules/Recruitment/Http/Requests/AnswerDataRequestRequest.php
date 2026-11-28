<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Models\DataRequest;
use Illuminate\Foundation\Http\FormRequest;

/** «Registrar respuesta» of an ARCO request: whoever attends the privacy of candidates; a request of another company is a 404. */
final class AnswerDataRequestRequest extends FormRequest
{
    private ?DataRequest $dataRequest = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('manage-candidate-privacy') !== true) {
            return false;
        }

        $id = $this->route('request');
        $this->dataRequest = (is_string($id) ? DataRequest::query()->whereKey($id)->first() : null) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function dataRequest(): DataRequest
    {
        return $this->dataRequest ?? abort(404);
    }

    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}

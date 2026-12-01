<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Enums\DataRequestType;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\DataRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * «Cancelar sus datos» of an erasure, or of an opposition to every use (C-09): whoever attends the privacy of candidates,
 * only an open request of those kinds of someone still visible, of the company (404): a block already running keeps its day.
 */
final class CancelCandidateDataRequest extends FormRequest
{
    private ?DataRequest $dataRequest = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('manage-candidate-privacy') !== true) {
            return false;
        }

        $id = $this->route('request');
        $this->dataRequest = (is_string($id) ? DataRequest::query()->whereIn('type', [DataRequestType::Cancellation, DataRequestType::Opposition])->where('status', 'open')->whereIn('candidate_id', Candidate::query()->select('id')->whereNull('blocked_at'))->whereKey($id)->first() : null) ?? abort(404);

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

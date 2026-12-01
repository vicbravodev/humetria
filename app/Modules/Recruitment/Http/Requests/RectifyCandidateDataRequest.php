<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Enums\DataRequestType;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\DataRequest;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * «Corregir datos» of a rectification (C-09): the name and the phone, as the application form asks for them; never the email,
 * the key of the person's link. Whoever attends the privacy of candidates, only an open rectification of someone still visible, of the company (404).
 */
final class RectifyCandidateDataRequest extends FormRequest
{
    private ?DataRequest $dataRequest = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('manage-candidate-privacy') !== true) {
            return false;
        }

        $id = $this->route('request');
        $this->dataRequest = (is_string($id) ? DataRequest::query()->where('type', DataRequestType::Rectification)->where('status', 'open')->whereIn('candidate_id', Candidate::query()->select('id')->whereNull('blocked_at'))->whereKey($id)->first() : null) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150', 'regex:/\S/u'],
            'mobile' => ['nullable', 'string', new PhoneNumber],
        ];
    }

    public function dataRequest(): DataRequest
    {
        return $this->dataRequest ?? abort(404);
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
    }

    /** The phone in E.164, or null when RH took it away. */
    public function mobile(): ?string
    {
        $mobile = $this->string('mobile')->trim()->toString();

        return $mobile === '' ? null : (PhoneNumber::e164($mobile) ?? $mobile);
    }

    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}

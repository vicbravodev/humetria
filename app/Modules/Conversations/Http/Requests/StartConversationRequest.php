<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** «Escribir por WhatsApp» on a demo request: which request. */
final class StartConversationRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('attend-conversations');

        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['demo_request_id' => ['required', 'uuid']];
    }

    public function demoRequestId(): string
    {
        return $this->string('demo_request_id')->toString();
    }
}

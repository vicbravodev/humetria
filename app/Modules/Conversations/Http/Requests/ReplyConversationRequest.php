<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Text of the staff to the person: WhatsApp takes up to 4,096 characters. */
final class ReplyConversationRequest extends FormRequest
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
        return ['body' => ['required', 'string', 'max:4096']];
    }

    public function body(): string
    {
        return $this->string('body')->trim()->toString();
    }
}

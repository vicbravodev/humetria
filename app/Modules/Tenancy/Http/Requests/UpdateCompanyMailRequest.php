<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** The «Correo» card of «Configuración › Marca»: the sender name and the address for replies, both optional. The owner's. */
final class UpdateCompanyMailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-members');
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'sender_name' => ['nullable', 'string', 'max:80'],
            'reply_to' => ['nullable', 'string', 'email:rfc', 'max:254'],
        ];
    }

    /** The name it gave; null (empty) is its trade name. */
    public function senderName(): ?string
    {
        return $this->optional('sender_name');
    }

    public function replyTo(): ?string
    {
        return $this->optional('reply_to');
    }

    private function optional(string $field): ?string
    {
        $value = $this->string($field)->trim()->toString();

        return $value === '' ? null : $value;
    }
}

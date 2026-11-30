<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Support\PendingInbox;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/** Pendientes, of one tool or of all, a page at a time. Only for whoever some source of the company's modules applies to. */
final class PendingIndexRequest extends FormRequest
{
    public function authorize(PendingInbox $inbox): bool
    {
        $user = $this->user();

        return $user !== null && $inbox->applies($user);
    }

    /**
     * @return array<string, list<string|In>>
     */
    public function rules(): array
    {
        return [
            'tool' => ['nullable', 'string', Rule::in(array_values(PendingInbox::TOOLS))],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function tool(): ?string
    {
        return $this->filled('tool') ? $this->string('tool')->value() : null;
    }

    public function pageNumber(): int
    {
        return $this->integer('page', 1);
    }
}

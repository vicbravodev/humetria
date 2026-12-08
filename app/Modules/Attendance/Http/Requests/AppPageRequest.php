<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A list of the person's in the app (contract docs/api/firmas.md §4): which page, from 1. The person is the app's session, never
 * the query.
 */
final class AppPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['page' => ['nullable', 'integer', 'min:1', 'max:1000']];
    }

    public function page(): int
    {
        return $this->integer('page', 1);
    }
}

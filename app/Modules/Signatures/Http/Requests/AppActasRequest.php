<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * «Mis firmas» in the app (contract docs/api/firmas.md §2): which page of the person's actas, 20 a page, from 1. The person is
 * the app's session, never the query.
 */
final class AppActasRequest extends FormRequest
{
    /** The session of the app is the credential: the controller asks it who the person is. */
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

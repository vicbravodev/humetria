<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** «Los centros pueden cambiarla» (criterio 4.1): on or off. Only the owner moves it (the owner's own permission). */
final class AllowCenterRulesRequest extends FormRequest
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
        return ['allowed' => ['required', 'boolean']];
    }

    public function allowed(): bool
    {
        return $this->boolean('allowed');
    }
}

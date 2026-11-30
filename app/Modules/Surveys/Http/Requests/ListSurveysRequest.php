<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The list of surveys: one of its tabs (all, the person's own, the ones shared with them) and what was searched. */
final class ListSurveysRequest extends FormRequest
{
    public const array TABS = ['all', 'mine', 'shared'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:120']];
    }

    /** The tab asked for; any other is all. */
    public function tab(): string
    {
        $tab = $this->string('tab')->toString();

        return in_array($tab, self::TABS, true) ? $tab : 'all';
    }

    public function search(): string
    {
        return $this->string('q')->trim()->toString();
    }
}

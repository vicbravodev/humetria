<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Enums\CareersValueIcon;
use App\Modules\Recruitment\Support\CareersPageChanges;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One or a few sections of the careers page, each whole: every sheet of the tab sends its own. Whoever configures recruitment
 * only. The limits are those of the approved design.
 */
final class CareersPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-recruitment-settings') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'headline' => ['sometimes', 'nullable', 'string', 'max:90'],
            'pitch' => ['sometimes', 'nullable', 'string', 'max:600'],
            'facts' => ['sometimes', 'array', 'max:3'],
            'facts.*.value' => ['required', 'string', 'max:20'],
            'facts.*.label' => ['required', 'string', 'max:60'],
            'values' => ['sometimes', 'array', 'max:4'],
            'values.*.icon' => ['required', Rule::enum(CareersValueIcon::class)],
            'values.*.title' => ['required', 'string', 'max:60'],
            'values.*.text' => ['required', 'string', 'max:300'],
            'benefits' => ['sometimes', 'array', 'max:12'],
            'benefits.*' => ['required', 'string', 'max:80'],
            'steps' => ['sometimes', 'array', 'min:1', 'max:6'],
            'steps.*.title' => ['required', 'string', 'max:60'],
            'steps.*.text' => ['nullable', 'string', 'max:160'],
            'steps.*.time' => ['required', 'string', 'max:40'],
            'testimonials' => ['sometimes', 'array', 'max:3'],
            'testimonials.*.id' => ['nullable', 'uuid'],
            'testimonials.*.text' => ['required', 'string', 'max:400'],
            'testimonials.*.name' => ['required', 'string', 'max:80'],
            'testimonials.*.role' => ['required', 'string', 'max:80'],
            'testimonials.*.tenure' => ['nullable', 'string', 'max:40'],
            'testimonials.*.consent' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'facts.max' => 'Son 3 datos a lo más.',
            'values.max' => 'Son 4 valores a lo más.',
            'benefits.max' => 'Son 12 prestaciones a lo más.',
            'steps.min' => 'El proceso necesita al menos un paso.',
            'steps.max' => 'Son 6 pasos a lo más.',
            'testimonials.max' => 'Son 3 testimonios a lo más.',
        ];
    }

    public function changes(): CareersPageChanges
    {
        return new CareersPageChanges(
            proposal: $this->proposal(),
            facts: $this->items('facts', fn (string $at): array => ['value' => $this->string("{$at}.value")->toString(), 'label' => $this->string("{$at}.label")->toString()]),
            values: $this->items('values', fn (string $at): array => ['icon' => $this->string("{$at}.icon")->toString(), 'title' => $this->string("{$at}.title")->toString(), 'text' => $this->string("{$at}.text")->toString()]),
            benefits: $this->items('benefits', fn (string $at): string => $this->string($at)->toString()),
            steps: $this->items('steps', fn (string $at): array => ['title' => $this->string("{$at}.title")->toString(), 'text' => $this->text("{$at}.text"), 'time' => $this->string("{$at}.time")->toString()]),
            testimonials: $this->items('testimonials', fn (string $at): array => [
                'id' => $this->text("{$at}.id"),
                'text' => $this->string("{$at}.text")->toString(),
                'name' => $this->string("{$at}.name")->toString(),
                'role' => $this->string("{$at}.role")->toString(),
                'tenure' => $this->text("{$at}.tenure"),
                'consent' => $this->boolean("{$at}.consent"),
            ]),
        );
    }

    /**
     * Each item of a list the request sent, by its place; null when it did not send that list.
     *
     * @template T
     *
     * @param  callable(string): T  $item  Given the item's key (`facts.0`).
     * @return list<T>|null
     */
    private function items(string $list, callable $item): ?array
    {
        if (! $this->has($list)) {
            return null;
        }

        // A sheet sends the item it edits after the others: the places decide the order, not the arrival.
        $indexes = array_keys($this->array($list));
        sort($indexes);

        return array_map(fn (int|string $index): mixed => $item("{$list}.{$index}"), $indexes);
    }

    /** @return array{headline?: string|null, pitch?: string|null}|null Only the parts it sent: a sheet may send one alone. */
    private function proposal(): ?array
    {
        $proposal = [];

        if ($this->has('headline')) {
            $proposal['headline'] = $this->text('headline');
        }

        if ($this->has('pitch')) {
            $proposal['pitch'] = $this->text('pitch');
        }

        return $proposal === [] ? null : $proposal;
    }

    private function text(string $key): ?string
    {
        return $this->filled($key) ? $this->string($key)->trim()->toString() : null;
    }
}

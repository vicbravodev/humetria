<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use App\Modules\Surveys\Enums\EntryChannel;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new application of a survey the person manages: its name, its days (dates in Mexico's time), how people enter, the
 * values of its fields, its audience by roster and, optionally, how many people it expects. What the fields and the
 * audience hold is CreateApplication's to check. `launch` launches it at once instead of keeping it as a draft.
 */
final class StoreApplicationRequest extends FormRequest
{
    use ManagesSurvey;

    public const int MAX_EXPECTED = 100000;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'entry' => ['required', 'string', Rule::enum(EntryChannel::class)],
            'opens_on' => ['required', 'date_format:Y-m-d'],
            'closes_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:opens_on'],
            'field_values' => ['nullable', 'array'],
            'audience' => ['nullable', 'array'],
            'audience.work_center_ids' => ['array'],
            'audience.work_center_ids.*' => ['uuid'],
            'audience.area_ids' => ['array'],
            'audience.area_ids.*' => ['uuid'],
            'expected_count' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_EXPECTED],
            'launch' => ['boolean'],
        ];
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
    }

    public function entry(): EntryChannel
    {
        return EntryChannel::from($this->string('entry')->toString());
    }

    public function opensOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('opens_on')->toString());
    }

    public function closesOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('closes_on')->toString());
    }

    /** @return array<array-key, mixed> */
    public function fieldValues(): array
    {
        $values = $this->input('field_values');

        return is_array($values) ? $values : [];
    }

    /** @return array{work_center_ids?: list<string>, area_ids?: list<string>} empty when none was sent */
    public function audience(): array
    {
        if (! is_array($this->input('audience'))) {
            return [];
        }

        return ['work_center_ids' => $this->ids('audience.work_center_ids'), 'area_ids' => $this->ids('audience.area_ids')];
    }

    public function expectedCount(): ?int
    {
        return $this->filled('expected_count') ? $this->integer('expected_count') : null;
    }

    public function launch(): bool
    {
        return $this->boolean('launch');
    }

    /** @return list<string> */
    private function ids(string $key): array
    {
        $ids = $this->input($key);

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }
}

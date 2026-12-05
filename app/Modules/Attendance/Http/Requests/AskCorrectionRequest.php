<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Actions\RequestCorrection;
use App\Modules\Attendance\Data\CorrectionChange;
use App\Modules\Attendance\Enums\MarkType;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * A person asks RH to correct their record: the signature of their linked device, what they ask to change (`changes`, each
 * with the mark that is wrong, `mark_id`, none for one they forgot; its type; and the time they propose as their clock reads
 * it, `proposed_at`, 'Y-m-d H:i' local) and why, in plain text. `start` names the week to give back.
 */
final class AskCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'credential' => ['required', 'array'],
            'changes' => ['required', 'array', 'list', 'min:1', 'max:'.RequestCorrection::MAX_PENDING],
            'changes.*' => ['required', 'array'],
            'changes.*.mark_id' => ['nullable', 'uuid'],
            'changes.*.mark_type' => ['required', Rule::enum(MarkType::class)],
            'changes.*.proposed_at' => ['required', 'date_format:Y-m-d H:i'],
            'reason' => ['required', 'string', 'min:'.RequestCorrection::MIN_REASON, 'max:'.RequestCorrection::MAX_REASON, 'not_regex:'.RequestCorrection::CONTROL_CHARACTERS],
            'start' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<mixed>
     */
    public function credential(): array
    {
        return $this->array('credential');
    }

    /**
     * The marks of the record the changes name.
     *
     * @return list<string>
     */
    public function markIds(): array
    {
        return array_values(array_filter(array_map(fn (int $place): ?string => $this->markId($place), $this->places())));
    }

    /**
     * The changes asked, each time read in the zone the person's clock showed it: where the mark was taken, or the center of
     * the person (known once the signature names them) for a mark added.
     *
     * @param  array<array-key, mixed>  $zones  by mark id
     * @return list<CorrectionChange>
     */
    public function changes(array $zones, string $center): array
    {
        return array_map(function (int $place) use ($zones, $center): CorrectionChange {
            $markId = $this->markId($place);
            $zone = $zones[$markId ?? ''] ?? null;

            return new CorrectionChange(
                $markId,
                $this->enum("changes.{$place}.mark_type", MarkType::class) ?? throw new LogicException('The type was not validated.'),
                CarbonImmutable::createFromFormat('!Y-m-d H:i', $this->string("changes.{$place}.proposed_at")->toString(), is_string($zone) ? $zone : $center)
                    ?: throw new LogicException('The time was not validated.'),
            );
        }, $this->places());
    }

    /**
     * @return list<int>
     */
    private function places(): array
    {
        return range(0, count($this->array('changes')) - 1);
    }

    private function markId(int $place): ?string
    {
        return $this->filled("changes.{$place}.mark_id") ? $this->string("changes.{$place}.mark_id")->toString() : null;
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }

    public function start(): ?CarbonImmutable
    {
        return $this->filled('start') ? CarbonImmutable::createFromFormat('!Y-m-d', $this->string('start')->toString()) ?: null : null;
    }
}

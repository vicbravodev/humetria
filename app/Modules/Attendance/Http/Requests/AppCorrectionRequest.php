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
 * The app asks RH to correct the person's record (contract docs/api/jornada.md §2): the challenge given for corrections and the
 * phone's signature of it, what changes (`changes`, each with the mark that is wrong, `markId`, none for one they forgot; its
 * type; and the time they propose as their clock read it, `proposedAt`, 'Y-m-d H:i' local) and why. `start` names the week to
 * give back. The person is the app's session, never the body.
 */
final class AppCorrectionRequest extends FormRequest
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
            'challenge' => ['required', 'string', 'max:100'],
            'signature' => ['required', 'string', 'max:200'],
            'changes' => ['required', 'array', 'list', 'min:1', 'max:'.RequestCorrection::MAX_PENDING],
            'changes.*' => ['required', 'array'],
            'changes.*.markId' => ['nullable', 'uuid'],
            'changes.*.type' => ['required', Rule::enum(MarkType::class)],
            'changes.*.proposedAt' => ['required', 'date_format:Y-m-d H:i'],
            'reason' => ['required', 'string', 'min:'.RequestCorrection::MIN_REASON, 'max:'.RequestCorrection::MAX_REASON, 'not_regex:'.RequestCorrection::CONTROL_CHARACTERS],
            'start' => ['nullable', 'date_format:Y-m-d'],
        ];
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
     * The changes asked, each time read in the zone the person's clock showed it: where the mark was taken, or the person's
     * center for a mark added.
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
                $this->enum("changes.{$place}.type", MarkType::class) ?? throw new LogicException('The type was not validated.'),
                CarbonImmutable::createFromFormat('!Y-m-d H:i', $this->string("changes.{$place}.proposedAt")->toString(), is_string($zone) ? $zone : $center)
                    ?: throw new LogicException('The time was not validated.'),
            );
        }, $this->places());
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }

    public function start(): ?CarbonImmutable
    {
        return $this->filled('start') ? CarbonImmutable::createFromFormat('!Y-m-d', $this->string('start')->toString()) ?: null : null;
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
        $id = $this->string("changes.{$place}.markId")->toString();

        return $id === '' ? null : $id;
    }
}

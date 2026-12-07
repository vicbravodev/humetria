<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The app asks for one of the person's weeks (contract docs/api/jornada.md §1.1): `start`, any date of it (Y-m-d), or none for
 * the last week that is over. The person is the app's session, never the query.
 */
final class AppWeekRequest extends FormRequest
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
        return ['start' => ['nullable', 'date_format:Y-m-d']];
    }

    public function start(): ?CarbonImmutable
    {
        return $this->filled('start') ? CarbonImmutable::createFromFormat('!Y-m-d', $this->string('start')->toString()) ?: null : null;
    }
}

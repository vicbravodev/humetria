<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Support\CompanyPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A center's own rules (criterio 4.1): each one empty to inherit the company's, and the reason to loosen one (up to 500
 * characters). Whoever manages attendance sets them, only while the owner lets the centers change them.
 */
final class CenterRulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-attendance') === true && CompanyPolicy::current()->centers_may_override;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Rule::in, not Rule::enum: the enum rule ignores the custom message of lang/es/validation.php.
            'out_of_zone' => ['present', 'nullable', Rule::in(array_column(OutOfZoneRule::cases(), 'value'))],
            'require_qr_onsite' => ['present', 'nullable', 'boolean'],
            'require_qr_breaks' => ['present', 'nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function outOfZone(): ?OutOfZoneRule
    {
        return $this->enum('out_of_zone', OutOfZoneRule::class);
    }

    public function qrOnsite(): ?bool
    {
        return $this->filled('require_qr_onsite') ? $this->boolean('require_qr_onsite') : null;
    }

    public function qrBreaks(): ?bool
    {
        return $this->filled('require_qr_breaks') ? $this->boolean('require_qr_breaks') : null;
    }

    public function reason(): ?string
    {
        return $this->filled('reason') ? $this->string('reason')->toString() : null;
    }
}

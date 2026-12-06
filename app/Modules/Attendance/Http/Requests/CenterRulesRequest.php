<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Support\CompanyPolicy;
use App\Modules\Attendance\Support\LegalLimits;
use App\Modules\Tenancy\Contracts\Timezones;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A center's own rules (criterio 4.1): each one empty to inherit the company's, and the reason to loosen one (up to 500
 * characters). The tolerance (0 to 120 minutes), the authorization of overtime and the internal cap (0, no cap, to the legal
 * one of the year in course where the company is) may be left out: then the center keeps what it had. Whoever manages
 * attendance sets them, only while the owner lets the centers change them.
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
    public function rules(Timezones $timezones): array
    {
        return [
            // Rule::in, not Rule::enum: the enum rule ignores the custom message of lang/es/validation.php.
            'out_of_zone' => ['present', 'nullable', Rule::in(array_column(OutOfZoneRule::cases(), 'value'))],
            'require_qr_onsite' => ['present', 'nullable', 'boolean'],
            'require_qr_breaks' => ['present', 'nullable', 'boolean'],
            'late_tolerance_minutes' => ['sometimes', 'nullable', 'integer', 'between:0,120'],
            'overtime_requires_authorization' => ['sometimes', 'nullable', 'boolean'],
            'internal_overtime_cap_hours' => ['sometimes', 'nullable', 'integer', 'between:0,'.LegalLimits::currentWeeklyOvertimeCapHours($timezones)],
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

    public function lateTolerance(): ?int
    {
        return $this->has('late_tolerance_minutes') ? ($this->filled('late_tolerance_minutes') ? $this->integer('late_tolerance_minutes') : null) : $this->current()?->late_tolerance_minutes;
    }

    public function requiresAuthorization(): ?bool
    {
        return $this->has('overtime_requires_authorization') ? ($this->filled('overtime_requires_authorization') ? $this->boolean('overtime_requires_authorization') : null) : $this->current()?->overtime_requires_authorization;
    }

    public function capHours(): ?int
    {
        return $this->has('internal_overtime_cap_hours') ? ($this->filled('internal_overtime_cap_hours') ? $this->integer('internal_overtime_cap_hours') : null) : $this->current()?->internal_overtime_cap_hours;
    }

    /** The center's rules as they are, for what the request leaves out. */
    private function current(): ?AttendanceCenterMode
    {
        return once(fn (): ?AttendanceCenterMode => AttendanceCenterMode::query()->where('work_center_id', $this->route('workCenter'))->first());
    }
}

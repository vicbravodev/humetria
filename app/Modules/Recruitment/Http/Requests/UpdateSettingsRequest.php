<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Support\SettingsChanges;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The settings of Reclutamiento, one or a few at a time: each row of the page sends only its own. Whoever configures
 * recruitment only.
 */
final class UpdateSettingsRequest extends FormRequest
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
            'retention_months' => ['sometimes', 'integer', 'between:1,60'],
            'talent_pool_months' => ['sometimes', 'integer', 'between:6,60'],
            'rejection_delay_hours' => ['sometimes', 'integer', 'between:0,72'],
            'offers_always_need_approval' => ['sometimes', 'boolean'],
            'ai_enabled' => ['sometimes', 'boolean'],
            'privacy_notice' => ['sometimes', 'required', 'string', 'max:20000'],
        ];
    }

    public function changes(): SettingsChanges
    {
        return new SettingsChanges(
            retentionMonths: $this->has('retention_months') ? $this->integer('retention_months') : null,
            talentPoolMonths: $this->has('talent_pool_months') ? $this->integer('talent_pool_months') : null,
            rejectionDelayHours: $this->has('rejection_delay_hours') ? $this->integer('rejection_delay_hours') : null,
            offersAlwaysNeedApproval: $this->has('offers_always_need_approval') ? $this->boolean('offers_always_need_approval') : null,
            aiEnabled: $this->has('ai_enabled') ? $this->boolean('ai_enabled') : null,
            privacyNotice: $this->has('privacy_notice') ? $this->string('privacy_notice')->trim()->toString() : null,
        );
    }
}

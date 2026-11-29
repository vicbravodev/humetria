<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

/** The settings of Reclutamiento a form changes: null leaves one as it is. */
final readonly class SettingsChanges
{
    public function __construct(
        public ?int $retentionMonths = null,
        public ?int $talentPoolMonths = null,
        public ?int $rejectionDelayHours = null,
        public ?bool $offersAlwaysNeedApproval = null,
        public ?bool $aiEnabled = null,
        public ?string $privacyNotice = null,
    ) {}

    /** @return array<string, int|bool|string> the columns that change, by name */
    public function columns(): array
    {
        return array_filter([
            'retention_months' => $this->retentionMonths,
            'talent_pool_months' => $this->talentPoolMonths,
            'rejection_delay_hours' => $this->rejectionDelayHours,
            'offers_always_need_approval' => $this->offersAlwaysNeedApproval,
            'ai_enabled' => $this->aiEnabled,
            'privacy_notice' => $this->privacyNotice,
        ], fn (int|bool|string|null $value): bool => $value !== null);
    }
}

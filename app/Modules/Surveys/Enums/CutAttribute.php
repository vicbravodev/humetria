<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Enums;

/** What an anonymous result can be cut by, one at a time: the coarse group each response carries from its invitation. */
enum CutAttribute: string
{
    case WorkCenter = 'work_center';
    case Area = 'area';
    case TenureBand = 'tenure_band';

    /** The column of survey_responses that holds the group. */
    public function column(): string
    {
        return match ($this) {
            self::WorkCenter => 'work_center_id',
            self::Area => 'area_id',
            self::TenureBand => 'tenure_band',
        };
    }
}

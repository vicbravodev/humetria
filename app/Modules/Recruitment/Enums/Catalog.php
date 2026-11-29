<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

use App\Modules\Recruitment\Models\RejectionReason;
use App\Modules\Recruitment\Models\Source;
use Illuminate\Database\Eloquent\Builder;

/** The catalogs a company keeps for its recruitment, as their URLs name them: both are a list of names that can be archived. */
enum Catalog: string
{
    case RejectionReasons = 'rejection-reasons';
    case Sources = 'sources';

    /** @return Builder<RejectionReason>|Builder<Source> */
    public function query(): Builder
    {
        return match ($this) {
            self::RejectionReasons => RejectionReason::query(),
            self::Sources => Source::query(),
        };
    }
}

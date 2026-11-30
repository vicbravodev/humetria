<?php

declare(strict_types=1);

namespace App\Modules\Engagement\Support\Audience;

use App\Modules\Engagement\Enums\CutAttribute;
use App\Support\CellGeneralizer;
use Closure;

/**
 * Coarsens the segments of the invited people until none is small enough to point at someone (CellGeneralizer). Tenure
 * goes first, then area, work center and manager group: the finest and the least useful to act on go before the ones a
 * plan is made on.
 */
final class SegmentGeneralizer
{
    /** @var list<CutAttribute> */
    private const array ORDER = [CutAttribute::Tenure, CutAttribute::Area, CutAttribute::WorkCenter, CutAttribute::Manager]; // @pest-mutate-ignore: RemoveArrayItem

    /**
     * @param  array<string, Segment>  $segments  by row id
     * @param  Closure(int): bool  $met  whether a group of that many people may be shown
     * @return array<string, Segment> the same ids
     */
    public static function generalize(array $segments, Closure $met): array
    {
        $rows = array_map(fn (Segment $segment): array => [
            CutAttribute::WorkCenter->value => $segment->workCenterId,
            CutAttribute::Area->value => $segment->areaId,
            CutAttribute::Tenure->value => $segment->tenure,
            CutAttribute::Manager->value => $segment->managerGroupId,
        ], $segments);
        $order = array_map(fn (CutAttribute $field): string => $field->value, self::ORDER);

        return array_map(fn (array $row): Segment => new Segment(
            $row[CutAttribute::WorkCenter->value],
            $row[CutAttribute::Area->value],
            $row[CutAttribute::Tenure->value],
            $row[CutAttribute::Manager->value],
        ), CellGeneralizer::generalize($rows, $order, $met));
    }
}

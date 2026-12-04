<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Support\Facades\DB;

/**
 * Where each of these marks comes from when it, or the root of its chain of corrections, was made without a connection
 * (criterio 3.3.1): the key that signed its delivery, whether the mark is that root itself (`untouched`), the review in
 * force of the root and who made it, the root's own time and zone, and whether its delivery was flagged with no position. A mark with no such root is left out. One query,
 * none without marks.
 */
final class OfflineOrigins
{
    /**
     * @param  list<string>  $markIds
     * @return array<string, array{signer: string, untouched: bool, decision: string|null, markedAt: string|null, timezone: string|null, reviewerId: int|null, reviewedAt: string|null, positionMissing: bool}> by mark id
     */
    public static function of(array $markIds): array
    {
        if ($markIds === []) {
            return [];
        }

        $tenant = resolve(CurrentTenant::class)->id();
        $rows = DB::select(
            'with recursive chain (mark_id, current_id, corrects_id) as (
                select id, id, corrects_mark_id from attendance_marks where tenant_id = ? and id = any(?::uuid[])
                union all
                select chain.mark_id, marks.id, marks.corrects_mark_id from chain
                    join attendance_marks marks on marks.tenant_id = ? and marks.id = chain.corrects_id
            )
            select chain.mark_id, deliveries.signer_type, deliveries.review_flags, (chain.mark_id = chain.current_id)::int as untouched,
                roots.marked_at, roots.timezone, review.decision, review.reviewer_id, review.created_at
            from chain
                join attendance_offline_marks deliveries on deliveries.tenant_id = ? and deliveries.mark_id = chain.current_id
                join attendance_marks roots on roots.tenant_id = ? and roots.id = chain.current_id
                left join lateral (
                    select reviews.decision, reviews.reviewer_id, reviews.created_at from attendance_mark_reviews reviews
                    where reviews.tenant_id = ? and reviews.mark_id = chain.current_id order by reviews.seq desc limit 1
                ) review on true
            where chain.corrects_id is null',
            [$tenant, '{'.implode(',', $markIds).'}', $tenant, $tenant, $tenant, $tenant],
        );
        $origins = [];

        foreach ($rows as $row) {
            if (is_object($row) && property_exists($row, 'mark_id') && is_string($row->mark_id) && property_exists($row, 'signer_type') && is_string($row->signer_type)) {
                $origins[$row->mark_id] = [
                    'signer' => $row->signer_type,
                    'untouched' => property_exists($row, 'untouched') && $row->untouched === 1,
                    'decision' => self::text($row, 'decision'),
                    'markedAt' => self::text($row, 'marked_at'),
                    'timezone' => self::text($row, 'timezone'),
                    'reviewerId' => property_exists($row, 'reviewer_id') && is_int($row->reviewer_id) ? $row->reviewer_id : null,
                    'reviewedAt' => self::text($row, 'created_at'),
                    // Whether its delivery came with no position to flag (criterio 3.3.1): a missing one lights `no_position`.
                    'positionMissing' => str_contains(self::text($row, 'review_flags') ?? '', '"no_position"'),
                ];
            }
        }

        return $origins;
    }

    private static function text(object $row, string $column): ?string
    {
        return property_exists($row, $column) && is_string($row->{$column}) ? $row->{$column} : null;
    }
}

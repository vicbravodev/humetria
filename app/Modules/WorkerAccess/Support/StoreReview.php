<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\WorkerAccess\Models\WorkerAccessLink;

/**
 * The settings of the stores' reviewers (config worker_access.app.review): a fixed code, the company and the person it enters
 * as. Off unless the three are there and the code can be a code.
 */
final class StoreReview
{
    /** Whether a typed code, already normalized (WorkerAccessLink::normalizeCode), is the review code; in constant time. */
    public static function matches(string $code): bool
    {
        $review = self::code();

        return $review !== null && hash_equals($review, $code);
    }

    /** The company the review code enters, by slug; read only after matches(). */
    public static function company(): string
    {
        return self::setting('company');
    }

    /** The person the review code enters as; read only after matches(). */
    public static function employee(): string
    {
        return self::setting('employee');
    }

    /** Whether this person is the reviewer while the access is on: they may keep several phones in use. */
    public static function isReviewer(string $employeeId): bool
    {
        return self::code() !== null && self::employee() === $employeeId;
    }

    private static function code(): ?string
    {
        $code = WorkerAccessLink::normalizeCode(self::setting('code'));

        return $code === null || self::company() === '' || self::employee() === '' ? null : $code;
    }

    private static function setting(string $key): string
    {
        return trim(config()->string("worker_access.app.review.{$key}"));
    }
}

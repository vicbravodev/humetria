<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Modules\Billing\Data\MessagePrice;

/**
 * The WhatsApp messages a company may send in the month: the lower of what its plan includes and the cap its owner set. A launch
 * reserves the messages it will send before it marks anything, all or none; each message that Meta accepts takes its place from
 * the hold, a failed one gives it back, and what nobody used is released every night. Without a plan a company has none.
 * The company is the current one.
 */
interface WhatsAppQuota
{
    /** The share of the month's quota a notice may use: what is left above it stays for invitations and launches. */
    public const int NOTICE_PERCENT = 80;

    /**
     * Holds `$count` messages of the current company, all or none, with one conditional statement.
     *
     * @throws \App\Modules\Billing\Exceptions\WhatsAppQuotaExceeded when they do not fit.
     */
    public function reserve(int $count): void;

    /**
     * Like reserve(), but says whether the messages fit instead of throwing; nothing is held when they do not. With `$percent`
     * below 100 they must fit under that share of the quota (a notice passes NOTICE_PERCENT).
     */
    public function tryReserve(int $count, int $percent = 100): bool;

    /** What one message of a template category (as Meta names it) is charged now: Meta's cost plus the margin. */
    public function price(string $category = 'UTILITY'): MessagePrice;
}

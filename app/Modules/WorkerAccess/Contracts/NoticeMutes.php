<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Contracts;

use App\Modules\Tenancy\Data\NoticeTopic;

/**
 * The notice topics people of the current company turned off on WhatsApp. Mail is never muted. The company sees only how
 * many people muted each topic, never who.
 */
interface NoticeMutes
{
    /**
     * @return list<NoticeTopic>
     */
    public function mutedTopics(string $employeeId): array;

    /**
     * @return array<string, int> topic => people who muted it, in the current company; topics nobody muted are absent.
     */
    public function counts(): array;
}

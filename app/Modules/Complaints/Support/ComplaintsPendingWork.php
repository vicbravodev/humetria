<?php

declare(strict_types=1);

namespace App\Modules\Complaints\Support;

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Complaints\Contracts\ComplaintsToAcknowledge;
use App\Modules\Complaints\Data\ComplaintToAcknowledge;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Tenancy\Contracts\Companies;

/**
 * The complaints assigned to the person that wait for their acknowledgment, as the panel lists them: the kind, the
 * reference and the deadline. Never what the complaint says, who presented it or whom it is about.
 */
final readonly class ComplaintsPendingWork implements PendingWork
{
    public function __construct(private ComplaintsToAcknowledge $waiting, private Companies $companies) {}

    public function module(): string
    {
        return 'complaints';
    }

    public function appliesTo(User $user): bool
    {
        return $user->can('handle-complaints');
    }

    public function count(User $user): int
    {
        return $this->waiting->count($user->id);
    }

    public function items(User $user, int $limit): array
    {
        $soonest = $this->waiting->soonest($user->id, $limit);
        $complaints = Complaint::query()->whereIn('id', array_map(fn (ComplaintToAcknowledge $complaint): string => $complaint->id, $soonest))
            ->get(['id', 'reference', 'received_on'])->keyBy('id');
        $slug = $this->companies->current()->slug;
        $items = [];

        foreach ($soonest as $waiting) {
            $complaint = $complaints->get($waiting->id);

            // Purged in between: nothing left to acknowledge.
            if ($complaint === null) {
                continue;
            }

            $items[] = new PendingItem(
                'complaints', $waiting->title, "Folio {$complaint->reference}", 'Sin datos de quien denuncia', $complaint->received_on->toDateString(),
                $waiting->dueOn, route('tenant.complaints.cases.show', [$slug, $waiting->id], false), 'Acusar recibo',
            );
        }

        return $items;
    }
}

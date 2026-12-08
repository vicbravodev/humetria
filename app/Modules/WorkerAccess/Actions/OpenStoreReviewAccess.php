<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Actions;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Enums\LinkKind;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use App\Modules\WorkerAccess\Support\PortalPeople;
use App\Modules\WorkerAccess\Support\StoreReview;
use Illuminate\Support\Facades\Log;

/**
 * The review code of the stores (StoreReview) opens a new invitation of the reviewer each time, as RH issues it, so a review
 * that takes days, on several phones, always finds one to spend. Null, issuing nothing, for any other code, when the access is
 * off, or when its company or person may not be entered.
 */
final readonly class OpenStoreReviewAccess
{
    public function __construct(private Companies $companies, private PortalPeople $people, private CreateAccessLink $links) {}

    /** @param  string  $code  as WorkerAccessLink::normalizeCode() reads it */
    public function handle(string $code): ?WorkerAccessLink
    {
        if (! StoreReview::matches($code) || $this->companies->enterBySlug(StoreReview::company()) === null) {
            return null;
        }

        $employeeId = StoreReview::employee();
        if ($this->people->find($employeeId)?->active !== true) {
            return null;
        }

        [$link] = $this->links->handle($employeeId, LinkKind::Issued);
        Log::info('worker_access.review_access_opened', ['link_id' => $link->id]);

        return $link;
    }
}

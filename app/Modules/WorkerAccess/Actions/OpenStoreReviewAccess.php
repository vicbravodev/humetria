<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Actions;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\WorkerAccess\Enums\LinkKind;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use App\Modules\WorkerAccess\Support\PortalPeople;
use App\Modules\WorkerAccess\Support\StoreReview;
use Illuminate\Support\Facades\Log;

/**
 * The review code of the stores (StoreReview) opens a new invitation of the reviewer each time, as RH issues it, so a review
 * that takes days, on several phones, always finds one to spend, issued in the name of the company's RH. Null, issuing nothing,
 * for any other code, when the access is off, or when its company, its person or an RH to issue it is missing.
 */
final readonly class OpenStoreReviewAccess
{
    public function __construct(private Companies $companies, private PortalPeople $people, private CreateAccessLink $links, private Members $members) {}

    /** @param  string  $code  as WorkerAccessLink::normalizeCode() reads it */
    public function handle(string $code): ?WorkerAccessLink
    {
        if (! StoreReview::matches($code) || $this->companies->enterBySlug(StoreReview::company()) === null) {
            return null;
        }

        // An invitation is always someone's of RH: the first who may manage the access of the company's people issues it.
        $issuer = $this->members->holding('manage-worker-access')[0] ?? null;
        $employeeId = StoreReview::employee();
        if ($issuer === null || $this->people->find($employeeId)?->active !== true) {
            return null;
        }

        [$link] = $this->links->handle($employeeId, LinkKind::Issued, $issuer->userId);
        Log::info('worker_access.review_access_opened', ['link_id' => $link->id]);

        return $link;
    }
}

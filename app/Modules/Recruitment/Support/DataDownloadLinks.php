<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * The link that answers a request for access (R27): the person downloads the copy of their data once, within 7 days, with
 * no session (so someone blocked meanwhile still gets what is owed). The pattern of CandidateLinks: a random token of 32
 * bytes, kept only as its sha256 on the request; a new one replaces it; opening it spends nothing, the button does.
 */
final readonly class DataDownloadLinks
{
    public const int DAYS = 7; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private Companies $companies) {}

    /** The address of a new link for the request, of the current company; the one before stops working. */
    public function issue(DataRequest $request): string
    {
        $token = bin2hex(random_bytes(32));
        DataRequest::query()->whereKey($request->id)->update([
            'download_token_hash' => hash('sha256', $token), 'download_expires_at' => CarbonImmutable::now()->addDays(self::DAYS), 'download_used_at' => null,
        ]);
        Log::info('recruitment.data_download_issued', ['data_request_id' => $request->id]);

        return route('careers.data.enter', [$this->companies->current()->slug, $token]);
    }

    /** Whether the link would still download, without spending it. */
    public function opens(string $token): bool
    {
        return $this->pending($token)->exists();
    }

    /** Spends the link: its request, or null when it does not open. Of two sends at once, only one gets it. */
    public function spend(string $token): ?DataRequest
    {
        $request = $this->pending($token)->first();

        if ($request === null || $this->pending($token)->whereKey($request->id)->update(['download_used_at' => CarbonImmutable::now()]) !== 1) {
            return null;
        }

        Log::info('recruitment.data_download_used', ['data_request_id' => $request->id]);

        return $request;
    }

    /** @return Builder<DataRequest> */
    private function pending(string $token): Builder
    {
        return DataRequest::query()->where('status', 'answered')->where('download_token_hash', hash('sha256', $token))
            ->whereNull('download_used_at')->where('download_expires_at', '>', CarbonImmutable::now());
    }
}

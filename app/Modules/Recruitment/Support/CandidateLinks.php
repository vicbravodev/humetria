<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateAccessToken;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The candidate's personal link to their own process, without an account (the pattern of WorkerAccess): a random token of
 * 32 bytes, kept only as its sha256, good once for 7 days; a new one voids the ones before. Spending it opens a cookie of
 * an hour, signed here (these pages encrypt no cookie), bound to the company and sent only to its status addresses.
 */
final readonly class CandidateLinks
{
    public const string COOKIE = 'candidate_access';

    public function __construct(private Companies $companies) {}

    /** The address of a new link for the candidate, of the current company. */
    public function issue(Candidate $candidate): string
    {
        $token = bin2hex(random_bytes(32));

        DB::transaction(function () use ($candidate, $token): void {
            CandidateAccessToken::query()->where('candidate_id', $candidate->id)->delete();
            CandidateAccessToken::query()->create([
                'tenant_id' => $candidate->tenant_id, 'candidate_id' => $candidate->id, 'token_hash' => hash('sha256', $token),
                'expires_at' => CarbonImmutable::now()->addDays(config()->integer('recruitment.candidate_link.days')),
            ]);
        });

        Log::info('recruitment.candidate_link_issued', ['candidate_id' => $candidate->id]);

        return route('careers.status.enter', [$this->companies->current()->slug, $token]);
    }

    /** Whether the link would still open, without spending it. */
    public function opens(string $token): bool
    {
        return $this->pending($token)->exists();
    }

    /**
     * Spends the link: the candidate it opens, or null when it does not (used, voided, expired, unknown, of another company).
     * One conditional UPDATE, so of two requests with the same link at once only one gets it.
     */
    public function spend(string $token): ?string
    {
        $link = $this->pending($token)->first();

        if ($link === null || $this->pending($token)->whereKey($link->id)->update(['used_at' => CarbonImmutable::now()]) !== 1) {
            return null;
        }

        Log::info('recruitment.candidate_link_used', ['candidate_id' => $link->candidate_id]);

        return $link->candidate_id;
    }

    /** The cookie of the candidate's hour: HttpOnly, Secure, Lax, and only under the company's status addresses. */
    public function cookie(string $candidateId): Cookie
    {
        $expires = CarbonImmutable::now()->addMinutes(config()->integer('recruitment.candidate_link.cookie_minutes'))->getTimestamp();

        $path = parse_url(route('careers.status.show', $this->companies->current()->slug), PHP_URL_PATH);

        return Cookie::create(self::COOKIE, $candidateId.'.'.$expires.'.'.$this->signature($candidateId, $expires), $expires,
            is_string($path) ? $path : '/', null, secure: true, httpOnly: true, raw: false, sameSite: Cookie::SAMESITE_LAX);
    }

    /** The candidate of the request's cookie, of the current company and within its hour; null otherwise. */
    public function candidate(Request $request): ?Candidate
    {
        $value = $request->cookies->get(self::COOKIE);
        $parts = is_string($value) ? explode('.', $value) : [];

        if (count($parts) !== 3 || ! Str::isUuid($parts[0]) || ! ctype_digit($parts[1]) || (int) $parts[1] <= CarbonImmutable::now()->getTimestamp()
            || ! hash_equals($this->signature($parts[0], (int) $parts[1]), $parts[2])) {
            return null;
        }

        return Candidate::query()->whereNull('blocked_at')->find($parts[0]);
    }

    private function signature(string $candidateId, int $expires): string
    {
        return hash_hmac('sha256', 'candidate_access|'.$this->companies->current()->id.'|'.$candidateId.'|'.$expires, config()->string('app.key'));
    }

    /** @return Builder<CandidateAccessToken> */
    private function pending(string $token): Builder
    {
        return CandidateAccessToken::query()->where('token_hash', hash('sha256', $token))->whereNull('used_at')->where('expires_at', '>', CarbonImmutable::now());
    }
}

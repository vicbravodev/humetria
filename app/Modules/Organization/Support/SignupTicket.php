<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

/**
 * The ticket the signup form carries: the signed proof that the page of this link was opened a moment ago. It stands where
 * the session's forgery token would (the form keeps no session): the second it was issued and a signature with the
 * application key over it and the link. A bot that sends at once, or a ticket too old, is refused; what stops a bot that
 * waits is the limit per address and per link. The pattern of the careers pages (ApplicationTicket).
 */
final readonly class SignupTicket
{
    public function issue(string $linkId): string
    {
        $issuedAt = now()->getTimestamp();

        return $issuedAt.'.'.$this->signature($linkId, $issuedAt);
    }

    /** Whether this application signed the ticket for this link, whatever its age. */
    public function signedFor(string $ticket, string $linkId): bool
    {
        [$issuedAt, $signature] = array_pad(explode('.', $ticket, 2), 2, '');

        return ctype_digit($issuedAt) && hash_equals($this->signature($linkId, (int) $issuedAt), $signature);
    }

    public function isValid(string $ticket, string $linkId): bool
    {
        if (! $this->signedFor($ticket, $linkId)) {
            return false;
        }

        $age = now()->getTimestamp() - (int) explode('.', $ticket, 2)[0];

        return $age >= config()->integer('organization.signup.ticket.min_seconds') && $age <= config()->integer('organization.signup.ticket.max_seconds');
    }

    private function signature(string $linkId, int $issuedAt): string
    {
        return hash_hmac('sha256', 'signup|'.$linkId.'|'.$issuedAt, config()->string('app.key'));
    }
}

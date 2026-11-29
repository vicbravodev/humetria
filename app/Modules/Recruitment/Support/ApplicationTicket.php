<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

/**
 * The ticket the application form carries: the signed proof that the page of this vacancy was opened a moment ago. It
 * stands where the session's forgery token would (the careers pages keep no session): the second it was issued and a
 * signature with the application key over it and the vacancy. A bot that submits at once, or a ticket too old, is refused;
 * what stops a bot that waits is the limit per address. The pattern of the complaints channel (TicketSigner).
 */
final readonly class ApplicationTicket
{
    public function issue(string $vacancyId): string
    {
        $issuedAt = now()->getTimestamp();

        return $issuedAt.'.'.$this->signature($vacancyId, $issuedAt);
    }

    public function isValid(string $ticket, string $vacancyId): bool
    {
        [$issuedAt, $signature] = array_pad(explode('.', $ticket, 2), 2, '');

        if (! ctype_digit($issuedAt) || ! hash_equals($this->signature($vacancyId, (int) $issuedAt), $signature)) {
            return false;
        }

        $age = now()->getTimestamp() - (int) $issuedAt;

        return $age >= config()->integer('recruitment.ticket.min_seconds') && $age <= config()->integer('recruitment.ticket.max_seconds');
    }

    private function signature(string $vacancyId, int $issuedAt): string
    {
        return hash_hmac('sha256', 'application|'.$vacancyId.'|'.$issuedAt, config()->string('app.key'));
    }
}

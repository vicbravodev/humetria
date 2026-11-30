<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Listeners;

use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;

/**
 * An email of a company (its notification hands the layout the company) goes out in its sender name (its trade name unless
 * it gave another), from the platform's verified address: the inbox reads «Acme», the domain stays the one that passes SPF
 * and DKIM. Its people's replies go to the address the company confirmed, when it has one. What the platform itself
 * tells a company (the notifications of Tenancy: a restriction, a trial, its tools) keeps the platform's name, though it
 * wears the company's logo; an email of no company keeps it too.
 */
final readonly class SendAsCompany
{
    private const string PLATFORM = 'App\\Modules\\Tenancy\\';

    public function handle(MessageSending $event): void
    {
        $company = $event->data['company'] ?? null;
        $notification = $event->data['__laravel_notification'] ?? null;
        $fromPlatform = is_string($notification) && str_starts_with($notification, self::PLATFORM);

        if (! $company instanceof CompanySummary || $fromPlatform) {
            return;
        }

        $event->message->from(new Address(config()->string('mail.from.address'), $company->sender()));

        if ($company->replyTo !== null) {
            $event->message->replyTo(new Address($company->replyTo));
        }
    }
}

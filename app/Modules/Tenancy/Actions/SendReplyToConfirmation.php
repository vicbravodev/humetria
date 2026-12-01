<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Notifications\ConfirmReplyToEmail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/**
 * Sends the address a company's replies should reach the link that confirms it: signed for 7 days and bound to that address
 * (`for`, its hash), so it is worth nothing once the address changes.
 */
final readonly class SendReplyToConfirmation
{
    private const int DAYS = 7; // @pest-mutate-ignore: IncrementInteger,DecrementInteger

    public function handle(Tenant $tenant): void
    {
        if ($tenant->reply_to === null || $tenant->reply_to_confirmed_at !== null) {
            throw new InvalidArgumentException('Only an address waiting for its confirmation gets the link.');
        }

        $link = URL::temporarySignedRoute('reply-to.show', now()->addDays(self::DAYS), ['tenant' => $tenant->id, 'for' => self::fingerprint($tenant->reply_to)]);

        Notification::route('mail', $tenant->reply_to)->notify(new ConfirmReplyToEmail($tenant->trade_name, $link));

        Log::info('tenant.reply_to_link_sent', ['tenant_id' => $tenant->id]);
    }

    /** What binds a link to one address without writing the address in it. */
    public static function fingerprint(string $address): string
    {
        return hash_hmac('sha256', $address, config()->string('app.key'));
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Actions\RecordAudit;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;

/**
 * The name a company's emails go out in (null: its trade name) and the address its people's replies should reach. A new
 * address waits, unused, until someone opens the link sent to it (SendReplyToConfirmation): the owner could type one that is
 * not theirs. Neither the address nor the name goes to the logs or the audit trail: only what changed.
 */
final readonly class SetCompanyMailIdentity
{
    public function __construct(private RecordAudit $audit, private SendReplyToConfirmation $sendConfirmation) {}

    /** @return bool whether a confirmation link went out */
    public function handle(Tenant $tenant, ?string $senderName, ?string $replyTo): bool
    {
        $replyTo = $replyTo === null ? null : mb_strtolower($replyTo);

        if ($tenant->mail_sender_name !== $senderName) {
            $tenant->update(['mail_sender_name' => $senderName]);
            Log::info('tenant.mail_sender_updated', ['tenant_id' => $tenant->id]);
            $this->audit->handle('tenant.mail_sender_updated', $tenant);
        }

        if ($tenant->reply_to === $replyTo) {
            return false;
        }

        $tenant->update(['reply_to' => $replyTo, 'reply_to_confirmed_at' => null]);

        if ($replyTo === null) {
            Log::info('tenant.reply_to_removed', ['tenant_id' => $tenant->id]);
            $this->audit->handle('tenant.reply_to_removed', $tenant);

            return false;
        }

        Log::info('tenant.reply_to_requested', ['tenant_id' => $tenant->id]);
        $this->audit->handle('tenant.reply_to_requested', $tenant);
        $this->sendConfirmation->handle($tenant);

        return true;
    }
}

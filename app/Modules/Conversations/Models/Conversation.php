<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Models;

use App\Concerns\SearchesText;
use Carbon\CarbonInterface;
use Database\Factories\Conversations\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A WhatsApp chat of the staff with whoever asked for a demo: one per phone. Platform data: it belongs to no tenant.
 *
 * @property string $id
 * @property string $demo_request_id The last demo request it was opened from.
 * @property string $contact_name Copied from that request, to list and search without joins.
 * @property string $company Copied from that request, to list and search without joins.
 * @property string $phone E.164.
 * @property string|null $wa_id The id Meta answers with, when it is not the number.
 * @property Carbon|null $last_inbound_at
 * @property Carbon $last_message_at
 * @property int $unread_count
 * @property bool $awaiting_reply The last message is the person's.
 * @property Carbon|null $closed_at The person asked us to stop writing.
 * @property int $unanswered_templates Resumes sent since the person last answered.
 * @property Carbon|null $last_template_at
 * @property Carbon|null $team_notified_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[UseFactory(ConversationFactory::class)]
final class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory, HasVersion4Uuids, SearchesText;

    /** Meta lets free text out only this long after the person's last message. */
    public const int WINDOW_HOURS = 24;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_inbound_at' => 'datetime',
            'last_message_at' => 'datetime',
            'unread_count' => 'integer',
            'awaiting_reply' => 'boolean',
            'closed_at' => 'datetime',
            'unanswered_templates' => 'integer',
            'last_template_at' => 'datetime',
            'team_notified_at' => 'datetime',
        ];
    }

    /** @return HasMany<ConversationMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class);
    }

    /** Whether free text can still go out: the person wrote less than 24 hours ago. */
    public function windowOpen(CarbonInterface $now): bool
    {
        return $this->last_inbound_at?->isAfter($now->copy()->subHours(self::WINDOW_HOURS)) ?? false;
    }
}

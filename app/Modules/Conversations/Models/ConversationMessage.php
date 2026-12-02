<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Models;

use App\Modules\Conversations\Enums\DownloadStatus;
use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Messaging\Data\FailureCause;
use Database\Factories\Conversations\ConversationMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One message of a conversation, either way. Platform data: it belongs to no tenant.
 *
 * @property string $id
 * @property string $conversation_id
 * @property MessageDirection $direction
 * @property MessageType $type
 * @property string|null $body
 * @property string|null $template
 * @property string|null $provider_message_id Meta's id (wamid); unique, so a repeated webhook is one message.
 * @property MessageStatus $status
 * @property int $attempt Which send of it this is: 1, and one more with each retry.
 * @property FailureCause|null $failure_cause
 * @property bool $automatic Sent by the platform, not by a person of the staff.
 * @property int|null $sent_by_user_id
 * @property string|null $file_disk
 * @property string|null $file_path
 * @property string|null $file_name
 * @property string|null $file_mime
 * @property int|null $file_size Bytes.
 * @property string|null $media_id Meta's id of the file.
 * @property DownloadStatus|null $download_status
 * @property Carbon $occurred_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Conversation $conversation
 */
#[Fillable(['direction', 'type', 'body', 'template', 'sent_by_user_id', 'provider_message_id', 'status', 'automatic', 'occurred_at', 'media_id', 'file_mime', 'file_name', 'download_status', 'file_disk', 'file_path', 'file_size'])]
#[UseFactory(ConversationMessageFactory::class)]
final class ConversationMessage extends Model
{
    /** @use HasFactory<ConversationMessageFactory> */
    use HasFactory, HasVersion4Uuids;

    /**
     * The failures after which Meta may still have delivered it (no answer, or an error of Meta's or ours mid-send): they count as
     * sent, so nothing sends them again by itself; only a person retries them.
     */
    public const array UNCERTAIN_CAUSES = [FailureCause::TimedOut, FailureCause::ServerError, FailureCause::UnknownError];

    /** The first send, as the column's default: a message just created must name it before it is read back. */
    protected $attributes = ['attempt' => 1];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => MessageDirection::class,
            'type' => MessageType::class,
            'status' => MessageStatus::class,
            'attempt' => 'integer',
            'failure_cause' => FailureCause::class,
            'automatic' => 'boolean',
            'file_size' => 'integer',
            'download_status' => DownloadStatus::class,
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * What travels to Meta with its current send and comes back with each status: the id alone for the first send, then the id
     * and the attempt, so a status of an earlier send is told apart.
     */
    public function callbackId(): string
    {
        return $this->attempt === 1 ? $this->id : $this->id.':'.$this->attempt;
    }

    /** A message of the staff that failed, and that a person may send again: never one that timed out (it may well have arrived). */
    public function retryable(): bool
    {
        return $this->direction === MessageDirection::Outbound && $this->status === MessageStatus::Failed && $this->failure_cause !== FailureCause::TimedOut;
    }

    /** It failed, but it may have reached the person all the same. */
    public function outcomeUncertain(): bool
    {
        return $this->status === MessageStatus::Failed && in_array($this->failure_cause, self::UNCERTAIN_CAUSES, true);
    }
}

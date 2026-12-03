<?php

declare(strict_types=1);

namespace Database\Factories\Conversations;

use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConversationMessage>
 */
final class ConversationMessageFactory extends Factory
{
    /**
     * @return array<model-property<ConversationMessage>, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'direction' => MessageDirection::Inbound,
            'type' => MessageType::Text,
            'body' => fake()->sentence(),
            'provider_message_id' => 'wamid.'.fake()->unique()->bothify('????????????????'),
            'status' => MessageStatus::Delivered,
            'occurred_at' => now(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories\Conversations;

use App\Modules\Conversations\Models\Conversation;
use App\Modules\Demos\Models\DemoRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
final class ConversationFactory extends Factory
{
    /**
     * @return array<model-property<Conversation>, mixed>
     */
    public function definition(): array
    {
        return [
            'demo_request_id' => DemoRequest::factory(),
            'contact_name' => fake()->name(),
            'company' => fake()->company(),
            'phone' => '+52'.fake()->unique()->numerify('55########'),
            'last_message_at' => now(),
        ];
    }
}

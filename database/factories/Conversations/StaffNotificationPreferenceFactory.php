<?php

declare(strict_types=1);

namespace Database\Factories\Conversations;

use App\Models\User;
use App\Modules\Conversations\Models\StaffNotificationPreference;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StaffNotificationPreference>
 */
final class StaffNotificationPreferenceFactory extends Factory
{
    /**
     * @return array<model-property<StaffNotificationPreference>, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories\Notifications;

use App\Modules\Notifications\Enums\AppPlatform;
use App\Modules\Notifications\Models\AppPushToken;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * The token of an iPhone nobody holds (64 hex characters, like the one APNs gives); `android()` gives one like FCM's.
 *
 * @extends Factory<AppPushToken>
 */
final class AppPushTokenFactory extends Factory
{
    protected $model = AppPushToken::class;

    /**
     * @return array<model-property<AppPushToken>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->createOne(['tenant_id' => $attributes['tenant_id']])->id,
            'credential_id' => (string) Str::uuid(),
            'platform' => AppPlatform::Ios,
            'token' => bin2hex(random_bytes(32)),
        ];
    }

    /** A phone on Google's push service. */
    public function android(): static
    {
        return $this->state(['platform' => AppPlatform::Android, 'token' => Str::random(22).':APA91b'.Str::random(134)]);
    }
}

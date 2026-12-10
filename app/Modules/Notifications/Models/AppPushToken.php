<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Notifications\Enums\AppPlatform;
use Carbon\CarbonImmutable;
use Database\Factories\Notifications\AppPushTokenFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Where the installed app of one phone of a person receives its notices: the token Apple (APNs) or Google (FCM) gave that phone,
 * one per key of the phone (`credential_id`). The token identifies the phone and never reaches a page, a log or the audit trail.
 * `tenant_id` is given when it is made: the trait only filters.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $credential_id
 * @property AppPlatform $platform
 * @property string $token
 * @property CarbonImmutable|null $last_success_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'employee_id', 'credential_id', 'platform', 'token', 'last_success_at'])]
#[Hidden(['token'])]
#[UseFactory(AppPushTokenFactory::class)]
final class AppPushToken extends Model
{
    /** @use HasFactory<AppPushTokenFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['platform' => AppPlatform::class, 'last_success_at' => 'immutable_datetime'];
    }
}

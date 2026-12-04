<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Models;

use Database\Factories\Conversations\StaffNotificationPreferenceFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How a person of the staff wants to hear of a new message: email and browser by default, WhatsApp only with a phone.
 * Platform data: it belongs to no tenant.
 *
 * @property int $id
 * @property int $user_id
 * @property bool $email
 * @property bool $browser
 * @property bool $whatsapp
 * @property string|null $whatsapp_phone E.164.
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[UseFactory(StaffNotificationPreferenceFactory::class)]
final class StaffNotificationPreference extends Model
{
    /** @use HasFactory<StaffNotificationPreferenceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email' => 'boolean',
            'browser' => 'boolean',
            'whatsapp' => 'boolean',
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Recruitment\Enums\DataRequestType;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\DataRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An ARCO request of a candidate, with the day it is due (20 days, LFPDPPP) and who answered it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $candidate_id
 * @property DataRequestType $type
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable $due_on
 * @property string $status
 * @property CarbonImmutable|null $answered_at
 * @property int|null $answered_by_user_id
 * @property string|null $download_token_hash the sha256 of the link to download the copy of an access request (DataDownloadLinks)
 * @property CarbonImmutable|null $download_expires_at
 * @property CarbonImmutable|null $download_used_at
 * @property CarbonImmutable|null $delivery_failed_at when the email of the answer could not be sent
 * @property CarbonImmutable|null $delivered_at when the answer reached the person: until then the request is owed (R28)
 * @property string|null $delivery_note how RH delivered it by other means
 * @property string|null $outcome what RH did when it answered it: `rectified` or `cancelled`; null for an answer alone
 * @property string|null $details what to correct, or the use they oppose, in the candidate's words (encrypted); null for an access or an erasure
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'candidate_id', 'type', 'received_at', 'due_on', 'status', 'answered_at', 'answered_by_user_id', 'download_token_hash', 'download_expires_at', 'download_used_at', 'delivery_failed_at', 'delivered_at', 'delivery_note', 'details', 'outcome'])]
#[UseFactory(DataRequestFactory::class)]
final class DataRequest extends Model
{
    /** @use HasFactory<DataRequestFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * The requests still owed (R28): open, or answered without the answer reaching the person yet. Their legal clock runs.
     *
     * @return Builder<self>
     */
    public static function owed(): Builder
    {
        return self::query()->whereNull('delivered_at');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DataRequestType::class,
            'received_at' => 'immutable_datetime',
            'due_on' => 'immutable_date',
            'answered_at' => 'immutable_datetime',
            'answered_by_user_id' => 'integer',
            'download_expires_at' => 'immutable_datetime',
            'download_used_at' => 'immutable_datetime',
            'delivery_failed_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'details' => 'encrypted',
        ];
    }
}

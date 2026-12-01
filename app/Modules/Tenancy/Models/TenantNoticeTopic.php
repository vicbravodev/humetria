<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Tenancy\Data\NoticeTopic;
use Database\Factories\Tenancy\TenantNoticeTopicFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One notice topic of a company: whether it goes by WhatsApp and whether the person may mute it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property NoticeTopic $topic
 * @property bool $whatsapp_enabled
 * @property bool $person_can_mute
 */
#[Table('company_notice_topics')]
#[Fillable(['tenant_id', 'topic', 'whatsapp_enabled', 'person_can_mute'])] // @pest-mutate-ignore: RemoveArrayItem
#[UseFactory(TenantNoticeTopicFactory::class)]
final class TenantNoticeTopic extends Model
{
    /** @use HasFactory<TenantNoticeTopicFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['topic' => NoticeTopic::class, 'whatsapp_enabled' => 'boolean', 'person_can_mute' => 'boolean'];
    }
}

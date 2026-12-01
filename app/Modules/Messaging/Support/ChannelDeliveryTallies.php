<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Support;

use App\Modules\Messaging\Contracts\DeliverySummary;
use App\Modules\Messaging\Data\ChannelDeliveryTally;
use App\Modules\Messaging\Enums\DeliveryStatus;
use App\Modules\Messaging\Models\Delivery;
use App\Modules\Tenancy\Contracts\CompanyChannels;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Data\ChannelSetting;
use App\Modules\Tenancy\Data\NoticeTopic;
use Carbon\CarbonImmutable;

final readonly class ChannelDeliveryTallies implements DeliverySummary
{
    private const array ORDER = ['mail', 'whatsapp'];

    /** The invitation types of the surveys (InvitationReference): their invitations and reminders are one notice topic. */
    private const array SURVEY_INVITATIONS = ['campaign_participant', 'engagement_invitation', 'survey_invitation_anonymous', 'survey_invitation_identified'];

    public function __construct(private CurrentTenant $tenant, private CompanyChannels $channels, private TemplateRegistry $templates) {}

    public function acceptedByTopicSince(CarbonImmutable $since): array
    {
        $rows = Delivery::query()->toBase()
            ->where('tenant_id', $this->tenant->id())
            ->where('channel', 'whatsapp')
            ->where('accepted_at', '>=', $since)
            ->groupBy('template', 'invitation_type')
            ->selectRaw('template, invitation_type, count(*) as accepted')
            ->get();

        $accepted = [];

        foreach ($rows as $row) {
            $template = is_string($row->template) ? $row->template : null;
            $topic = $this->topicOf($template, is_string($row->invitation_type) ? $row->invitation_type : '');

            if ($topic !== null) {
                $category = $this->templates->categoryOf($template)->value;
                $accepted[$topic->value][$category] = ($accepted[$topic->value][$category] ?? 0) + self::count($row->accepted);
            }
        }

        return $accepted;
    }

    private function topicOf(?string $template, string $invitationType): ?NoticeTopic
    {
        if (in_array($invitationType, self::SURVEY_INVITATIONS, true)) {
            return NoticeTopic::SurveyInvitations;
        }

        $definition = $template === null ? null : ($this->templates->all()[$template] ?? null);

        return $definition instanceof TemplateDefinition ? $definition->topic : null;
    }

    public function forSource(string $sourceType, string $sourceId, int $minimum): array
    {
        $tenantId = $this->tenant->id();
        $active = array_values(array_map(
            fn (ChannelSetting $setting): string => $setting->channel,
            array_filter($this->channels->settings($tenantId), fn (ChannelSetting $setting): bool => $setting->enabled),
        ));

        // One grouped query: the counts are all that leave it.
        $rows = Delivery::query()->toBase()
            ->where('tenant_id', $tenantId)
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->whereIn('channel', $active)
            ->groupBy('channel')
            ->selectRaw(
                'channel, count(*) as total, count(*) filter (where status in (?, ?)) as delivered, count(*) filter (where status in (?, ?, ?, ?)) as undelivered',
                [DeliveryStatus::Delivered->value, DeliveryStatus::Read->value, ...DeliveryStatus::undelivered()],
            )
            ->get()
            ->keyBy('channel');

        $tallies = [];

        foreach (self::ORDER as $channel) {
            $row = $rows->get($channel);

            if ($row !== null) {
                $tallies[] = $this->tally($channel, self::count($row->total), self::count($row->delivered), self::count($row->undelivered), $minimum);
            }
        }

        return $tallies;
    }

    private function tally(string $channel, int $total, int $delivered, int $undelivered, int $minimum): ChannelDeliveryTally
    {
        if ($total < $minimum) {
            return new ChannelDeliveryTally($channel, null, null, null, false);
        }

        return $undelivered < $minimum
            ? new ChannelDeliveryTally($channel, $total, null, null, true)
            : new ChannelDeliveryTally($channel, $total, $delivered, $undelivered, false);
    }

    private static function count(mixed $value): int
    {
        return is_int($value) ? $value : 0;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

use App\Modules\Messaging\Data\ChannelDeliveryTally;
use Carbon\CarbonImmutable;

/**
 * How the messages of a campaign or survey went, by channel, for the company in the current request: only aggregates, with the
 * minimum of rule 10 applied. It counts messages (an invitation, a reminder, a resend and a fallback are one each), not people, and
 * leaves out a channel the company has turned off.
 */
interface DeliverySummary
{
    /**
     * @param  string  $sourceType  an InvitationReference source constant (campaign, engagement_survey)
     * @param  int  $minimum  the minimum of people per group the campaign or survey froze when it launched (rule 10)
     * @return list<ChannelDeliveryTally> mail first, then WhatsApp; a channel with no messages is not there.
     */
    public function forSource(string $sourceType, string $sourceId, int $minimum): array;

    /**
     * The WhatsApp messages Meta accepted for the current company since `$since`, by notice topic and template category (as Meta
     * names it): counts only. A survey invitation or its reminder counts in `survey_invitations` by its invitation type; a message
     * with no notice topic (the portal invitation, a code) is not there.
     *
     * @return array<string, array<string, int>> topic => category => accepted
     */
    public function acceptedByTopicSince(CarbonImmutable $since): array;
}

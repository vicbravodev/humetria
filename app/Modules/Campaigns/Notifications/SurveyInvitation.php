<?php

declare(strict_types=1);

namespace App\Modules\Campaigns\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Campaigns\Enums\SurveyEmail;
use App\Modules\Campaigns\Support\CampaignClock;
use App\Modules\Messaging\Contracts\ChannelPicker;
use App\Modules\Messaging\Contracts\TracksDelivery;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Modules\Tenancy\Data\NoticeTopic;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email that carries a person's survey link, from their company and written as the survey speaks ("usted"). The
 * plain token lives only here and in the link.
 */
final class SurveyInvitation extends Notification implements MailBag, TracksDelivery
{
    public function __construct(
        private readonly SurveyEmail $email,
        private readonly string $token,
        private readonly string $name,
        private readonly CompanySummary $company,
        private readonly ?string $contact,
        private readonly string $workCenter,
        private readonly CarbonImmutable $closesOn,
        private readonly int $minutes,
        /** The minimum of people per group the campaign froze when it launched: the number promised to whoever answers. */
        private readonly int $minGroup,
        private readonly ?string $portalUrl = null,
        private readonly ?InvitationReference $reference = null,
    ) {}

    /**
     * How a person is reached: at most one route, the channel the company put first among the ones it has on for which the
     * person has a contact (rule 1 of the WhatsApp design). A reminder goes through WhatsApp only to whoever got the invitation
     * there (decision 2 of 2026-11-28), with the same link; whoever got it by mail is reminded by mail.
     *
     * @param  string|null  $invitedVia  the channel the invitation went through, for a reminder
     * @return array<string, string>
     */
    public static function routes(RosterEntry $person, bool $reminder = false, ?string $invitedVia = null): array
    {
        return resolve(ChannelPicker::class)->route($person->email, $person->mobile, ! $reminder || $invitedVia === 'whatsapp', NoticeTopic::SurveyInvitations);
    }

    /** The channel a person is reached by, or null when no channel the company has on reaches them. */
    public static function channel(RosterEntry $person, bool $reminder = false, ?string $invitedVia = null): ?string
    {
        return array_key_first(self::routes($person, $reminder, $invitedVia));
    }

    public function deliveryReference(): ?InvitationReference
    {
        return $this->reference;
    }

    /**
     * Every channel the person was routed on (see routes()).
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable ? array_values(array_filter(array_keys($notifiable->routes), is_string(...))) : [];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $lastDay = CarbonImmutable::parse($this->closesOn->format('Y-m-d'), config()->string('app.display_timezone'));
        // The last day, not a count of days: the panel counts from tomorrow and a count here said another number (H-13).
        $deadline = CampaignClock::daysToAnswer($this->closesOn) <= 1 ? 'Hoy es su último día' : 'Tiene hasta el '.$lastDay->isoFormat('dddd D [de] MMMM');
        [$subject, $action] = match ($this->email) {
            SurveyEmail::Invitation => ['Su opinión sobre su trabajo · evaluación confidencial', 'Contestar la evaluación'],
            SurveyEmail::Reminder => [$deadline.' para contestar su evaluación', 'Continuar la evaluación'],
            SurveyEmail::Trauma => ['Una evaluación breve después de lo ocurrido', 'Contestar la Guía I'],
            SurveyEmail::Seating => ['Unos minutos sobre los asientos y las pausas en su trabajo', 'Contestar la encuesta'],
        };

        return (new MailMessage)
            ->subject($subject)
            ->action($action, route('survey.show', $this->token))
            ->markdown("mail.campaigns.{$this->email->value}", [
                'name' => $this->name,
                'company' => $this->company,
                'portalUrl' => $this->portalUrl,
                'contact' => $this->contact,
                'workCenter' => $this->workCenter,
                'minutes' => $this->minutes,
                'groupNotice' => trans_choice('group-minimum.notice', $this->minGroup, ['minimum' => $this->minGroup]),
                'title' => $deadline.' para contestar',
                'lastDay' => $lastDay->isoFormat('D [de] MMMM'),
                'lastDayLong' => $lastDay->isoFormat('dddd D [de] MMMM'),
                'month' => mb_strtoupper(str_replace('.', '', $lastDay->isoFormat('MMM'))),
                'day' => $lastDay->day,
            ]);
    }

    public function mailBag(): string
    {
        return MailBag::CAMPAIGN;
    }
}

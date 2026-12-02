<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Messaging\Contracts\ChannelPicker;
use App\Modules\Messaging\Contracts\TemplateCatalog;
use App\Modules\Messaging\Contracts\TracksDelivery;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Support\SurveyClock;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Modules\Tenancy\Data\NoticeTopic;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email that carries a person's link to a survey of their company, written as the survey speaks («usted»): the invitation
 * and, with the same link, each reminder and the news of a later last day. It never names the survey nor any of its
 * questions: the inbox is not private. What it says of who sees the answers is the truth of the mode: an identified survey
 * keeps the name. The plain token lives only here and in the link.
 */
final class SurveyInvitation extends Notification implements MailBag, TracksDelivery
{
    public function __construct(
        private readonly bool $reminder,
        private readonly string $token,
        private readonly string $name,
        private readonly CompanySummary $company,
        private readonly ?string $contact,
        private readonly CarbonImmutable $closesOn,
        private readonly SurveyMode $mode,
        /** The minimum of people per group the application froze when it launched: the number promised to whoever answers. */
        private readonly int $minGroup,
        private readonly ?string $portalUrl = null,
        private readonly ?InvitationReference $reference = null,
    ) {}

    /**
     * How a person is reached: at most one route, the channel the company put first among the ones it has on for which the
     * person has a contact (every one that works in the demo). A reminder, or the news of a later last day, goes through WhatsApp
     * only to whoever the invitation reached there and while its template is on, with the same link; the rest get it by mail.
     *
     * @param  string|null  $invitedVia  the channel the invitation went through, for a reminder
     * @param  string|null  $template  the WhatsApp template of the reminder or the news
     * @return array<string, string>
     */
    public static function routes(RosterEntry $person, bool $reminder = false, ?string $invitedVia = null, ?string $template = null): array
    {
        $whatsApp = ! $reminder || ($invitedVia === 'whatsapp' && $template !== null && resolve(TemplateCatalog::class)->enabled($template));

        return resolve(ChannelPicker::class)->route($person->email, $person->mobile, $whatsApp, NoticeTopic::SurveyInvitations);
    }

    /** The one channel a person is reached by first, or null when no channel the company has on reaches them. */
    public static function channel(RosterEntry $person, bool $reminder = false, ?string $invitedVia = null, ?string $template = null): ?string
    {
        return array_key_first(self::routes($person, $reminder, $invitedVia, $template));
    }

    public function deliveryReference(): ?InvitationReference
    {
        return $this->reference;
    }

    /**
     * Every channel the person was routed on.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable ? array_values(array_filter(array_keys($notifiable->routes), is_string(...))) : [];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $lastDay = $this->closesOn->isoFormat('D [de] MMMM');
        // The last day, not a count of days, as in the climate surveys.
        $title = $this->closesOn->lessThanOrEqualTo(SurveyClock::today()) ? 'Hoy es su último día para contestar la encuesta' : 'Tiene hasta el '.$this->closesOn->isoFormat('dddd D [de] MMMM').' para contestar la encuesta';

        return (new MailMessage)
            ->subject($this->reminder ? $title : "{$this->company->tradeName} le invita a contestar una encuesta")
            ->action('Contestar la encuesta', route('surveys.respond.show', $this->token))
            ->markdown($this->reminder ? 'mail.surveys.reminder' : 'mail.surveys.invitation', [
                'name' => $this->name,
                'company' => $this->company,
                'portalUrl' => $this->portalUrl,
                'contact' => $this->contact,
                'privacyNotice' => $this->privacyNotice(),
                'title' => $title,
                'lastDay' => $lastDay,
            ]);
    }

    public function mailBag(): string
    {
        return MailBag::CAMPAIGN;
    }

    /** Who sees what the person answers: their name with it when identified; with no minimum (1), no promise but the warning. */
    private function privacyNotice(): string
    {
        return match (true) {
            $this->mode === SurveyMode::Identified => "Esta encuesta no es anónima: {$this->company->tradeName} verá sus respuestas con su nombre.",
            $this->minGroup > 1 => "El sistema no guarda quién contestó qué y solo muestra resultados de grupos de {$this->minGroup} personas o más.",
            default => 'El sistema no guarda quién contestó qué. '.trans_choice('group-minimum.notice', 1),
        };
    }
}

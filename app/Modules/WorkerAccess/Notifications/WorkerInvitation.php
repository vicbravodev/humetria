<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Messaging\Contracts\TracksDelivery;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * RH's invitation to a person's portal, with the link to create their key, from their company and in «usted». Sent as the link
 * is issued, never queued: the plain token must not reach the queue. By mail and by WhatsApp at once (`worker_invite_v2`, whose job
 * rebuilds the token from the link: InvitationLinks), on the routes IssueAccessLink picked.
 */
final class WorkerInvitation extends Notification implements MailBag, TracksDelivery
{
    /** @param  string|null  $code  the short code of the same link («K7Q4-MP2X»), for whoever opens it in the app */
    public function __construct(private readonly string $url, private readonly string $name, private readonly CompanySummary $company, private readonly ?InvitationReference $reference = null, private readonly ?string $code = null) {}

    /**
     * Every channel the person was routed on.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable ? array_values(array_filter(array_keys($notifiable->routes), is_string(...))) : [];
    }

    public function deliveryReference(): ?InvitationReference
    {
        return $this->reference;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject("Entre a su portal de {$this->company->tradeName}")
            ->greeting("Hola, {$this->name}")
            ->line("{$this->company->tradeName} le da acceso a su portal. Abra este enlace en su teléfono: ahí creará una llave de acceso con su huella, su rostro o su PIN. No necesita contraseña.")
            ->action('Crear mi llave', $this->url);

        if ($this->code !== null) {
            $mail->line("Si usa la app de Humetría, en lugar del enlace puede escribir este código: **{$this->code}**");
        }

        return $mail->line('El enlace sirve una sola vez y vence en '.config()->integer('worker_access.links.issued_hours').' horas. Es solo suyo: no lo comparta. Si su empresa le envía uno nuevo, el anterior deja de funcionar.');
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}

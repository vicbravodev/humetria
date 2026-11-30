<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Notifications;

use App\Models\User;
use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the owner of a company, and the superadmins, that its access (or its trial) ends on a given day. */
final class AccessEnding extends Notification implements MailBag, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @param  string  $lastDay  the last day with access as the reader reads it: "1 de enero". */
    public function __construct(private readonly CompanySummary $company, private readonly string $lastDay, private readonly bool $trial)
    {
        $this->afterCommit();
    }

    /** @return list<int> Seconds before the second and the third try. */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->company->tradeName;

        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => false])
            ->subject($this->trial ? "La prueba de {$name} en Humetría termina el {$this->lastDay}" : "El acceso de {$name} a Humetría termina el {$this->lastDay}")
            ->greeting($notifiable instanceof User ? "Hola, {$notifiable->name}" : 'Hola')
            ->line(($this->trial ? "La prueba de {$name}" : "El acceso de {$name}")." termina el {$this->lastDay}. Después de esa fecha el panel queda en solo lectura: se puede consultar y descargar, pero no cambiar nada ni mandar nada nuevo.")
            ->line($this->trial ? 'Para seguir sin interrupción, contrata un plan antes de esa fecha.' : 'Si ya pagaste, no tienes que hacer nada: el acceso se extiende al registrarse el pago. Si tienes dudas, contesta este correo.')
            ->action('Abrir Humetría', route('login'));
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}

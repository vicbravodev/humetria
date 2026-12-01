<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanyRoleSummary;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Modules\Tenancy\Enums\TenantRole;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * The email that carries the one-time link to join a company with a role. The plain token lives only here and in the link
 * (and in the queued job, encrypted, so neither Redis nor the Horizon dashboard shows it).
 */
final class InvitationEmail extends Notification implements MailBag, ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @return list<int> Seconds before the second and the third try. */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function __construct(
        private readonly string $tradeName,
        private readonly string $email,
        private readonly string $token,
        private readonly CarbonImmutable $expiresAt,
        private readonly CompanyRoleSummary $role,
        private readonly ?string $inviter,
        private readonly int $workCenters,
        private readonly int $people,
        private readonly bool $union = false,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = $this->inviter === null
            ? "Te invitaron a {$this->tradeName}"
            : Str::before($this->inviter, ' ')." te invitó a {$this->tradeName}";
        $expiresOn = $this->expiresAt->setTimezone(config()->string('app.display_timezone'));

        return (new MailMessage)
            ->subject($subject)
            ->action('Aceptar invitación', route('invitations.show', $this->token))
            ->markdown('mail.tenancy.invitation', [
                'tradeName' => $this->tradeName,
                'email' => $this->email,
                'inviter' => $this->inviter,
                'role' => $this->role->label,
                'does' => match (TenantRole::tryFrom($this->role->key)) {
                    TenantRole::Owner => $this->union
                        ? 'administrarás la cuenta, sus usuarios y su padrón de personas.'
                        : 'administrarás la cuenta, sus usuarios y las herramientas que tenga contratadas.',
                    TenantRole::Hr => $this->union
                        ? 'podrás administrar el padrón de personas y la compensación.'
                        : 'podrás dar de alta centros de trabajo y empleados, lanzar evaluaciones y ver sus resultados.',
                    TenantRole::Committee => 'podrás revisar y validar los lugares de trabajo de la NOM-037 (teletrabajo) de sus centros.',
                    TenantRole::Complaints => 'podrás atender, de forma confidencial, las quejas y denuncias que se te asignen en el canal de la empresa.',
                    TenantRole::Recruiter => 'podrás publicar vacantes, revisar candidatos y aprobar requisiciones y ofertas.',
                    TenantRole::Viewer => 'podrás ver sus centros de trabajo y, cuando haya evaluaciones, sus resultados.',
                    TenantRole::Accounting => 'podrás consultar los anticipos y reembolsos de la gente, liberar anticipos, revisar comprobantes y marcar lo pagado.',
                    // A role of the company's own: what it allows is whatever the owner switched on.
                    null => "podrás entrar a {$this->tradeName} con los permisos que te asignaron.",
                },
                'initials' => CompanySummary::initialsOf($this->tradeName),
                'size' => $this->size(),
                'expiresOn' => $expiresOn->isoFormat('D [de] MMMM'),
                'days' => (int) round(now()->diffInDays($this->expiresAt)),
            ]);
    }

    private function size(): string
    {
        // A union has no work centers: only the people in its padrón.
        if ($this->union) {
            return trans_choice('{0} Aún sin personas|{1} :count persona en el padrón|[2,*] :count personas en el padrón', $this->people);
        }

        if ($this->workCenters === 0) {
            return 'Aún sin centros de trabajo';
        }

        return trans_choice('{1} :count centro de trabajo|[2,*] :count centros de trabajo', $this->workCenters)
            .' · '.trans_choice('{0} sin personas|{1} :count persona|[2,*] :count personas', $this->people);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}

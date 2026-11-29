<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Asks a candidate, as «usted» and in the company's brand, to renew the talent pool before it ends: the text the company set, and their personal link, where they renew it. */
final class TalentPoolRenewal extends Notification implements MailBag
{
    /**
     * @param  array{subject: string, body: string}  $template
     * @param  array<string, string>  $variables  by name, without braces: candidato, vacante, empresa
     */
    public function __construct(
        private readonly CompanySummary $company,
        private readonly array $template,
        private readonly array $variables,
        private readonly string $statusUrl,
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
        return CandidateEmail::message($this->company, $this->template, $this->variables, $this->statusUrl, action: 'Renovar mi permiso');
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}

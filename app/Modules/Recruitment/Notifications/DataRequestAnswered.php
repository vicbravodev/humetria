<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Recruitment\Support\DataDownloadLinks;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a candidate, as «usted» and in the company's brand, that it answered their request about their data: the text the
 * company set and, to a request for access, the link to download the copy once (never the copy itself: it would stay in
 * mailboxes outside the company's retention).
 */
final class DataRequestAnswered extends Notification implements MailBag
{
    /**
     * @param  array{subject: string, body: string}  $template
     * @param  array<string, string>  $variables  by name, without braces: candidato, vacante, empresa
     * @param  string|null  $downloadUrl  the link to download the copy, to a request for access
     */
    public function __construct(
        private readonly CompanySummary $company,
        private readonly array $template,
        private readonly array $variables,
        private readonly ?string $downloadUrl,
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
        $mail = CandidateEmail::message($this->company, $this->template, $this->variables, $this->downloadUrl, action: 'Descargar mis datos');

        return $this->downloadUrl === null ? $mail : $mail->line('Descargará un archivo ZIP con sus datos: datos.json y los archivos que nos dio. El enlace sirve una sola vez y vence en '.DataDownloadLinks::DAYS.' días; si vence, pídanos otro.');
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}

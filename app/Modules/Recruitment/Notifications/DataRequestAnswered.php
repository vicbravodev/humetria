<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a candidate, as «usted» and in the company's brand, that it answered their request about their data: the text the company set, with the copy of their data when they asked for it. */
final class DataRequestAnswered extends Notification implements MailBag
{
    /**
     * @param  array{subject: string, body: string}  $template
     * @param  array<string, string>  $variables  by name, without braces: candidato, vacante, empresa
     * @param  string|null  $archive  the bytes of the ZIP with their data, to a request for access
     */
    public function __construct(
        private readonly CompanySummary $company,
        private readonly array $template,
        private readonly array $variables,
        private readonly ?string $archive,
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
        $mail = CandidateEmail::message($this->company, $this->template, $this->variables, null,
            $this->archive === null ? [] : ['Adjuntamos un archivo ZIP con sus datos: datos.json y los archivos que nos dio.']);

        return $this->archive === null ? $mail : $mail->attachData($this->archive, 'sus-datos.zip', ['mime' => 'application/zip']);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}

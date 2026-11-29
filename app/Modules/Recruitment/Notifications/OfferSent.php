<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a candidate, as «usted» and in the company's brand, that they have an offer: the company's text for it, its terms and their personal link to answer it. */
final class OfferSent extends Notification implements MailBag
{
    /**
     * @param  array{subject: string, body: string}  $template
     * @param  array<string, string>  $variables  by name, without braces: candidato, vacante, empresa
     * @param  list<string>  $terms  one line per term, after the company's text
     */
    public function __construct(
        private readonly CompanySummary $company,
        private readonly array $template,
        private readonly array $variables,
        private readonly string $statusUrl,
        private readonly array $terms,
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
        return CandidateEmail::message($this->company, $this->template, $this->variables, $this->statusUrl, $this->terms);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}

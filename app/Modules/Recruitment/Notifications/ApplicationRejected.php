<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a candidate, as «usted» and in the company's brand, that the company goes on with other people: the text it set for it (RecruitmentSettings), with its variables filled and their personal link. It leaves once the delay of the company passed. */
final class ApplicationRejected extends Notification implements MailBag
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
        return CandidateEmail::message($this->company, $this->template, $this->variables, $this->statusUrl);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}

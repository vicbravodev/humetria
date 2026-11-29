<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a candidate, as «usted» and in the company's brand, that their application arrived: the text the company set for
 * it (RecruitmentSettings), with its variables filled. Its first paragraph is the greeting, the others its lines.
 */
final class ApplicationReceived extends Notification implements MailBag
{
    /**
     * @param  array<string, string>  $variables  by name, without braces: candidato, vacante, empresa
     */
    public function __construct(
        private readonly CompanySummary $company,
        private readonly string $subject,
        private readonly string $body,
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
        return CandidateEmail::message($this->company, ['subject' => $this->subject, 'body' => $this->body], $this->variables, $this->statusUrl);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}

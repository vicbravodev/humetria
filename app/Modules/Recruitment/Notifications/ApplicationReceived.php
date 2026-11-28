<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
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
        $paragraphs = array_values(array_filter(array_map(trim(...), preg_split('/\R\s*\R/u', $this->fill($this->body)) ?: []), fn (string $paragraph): bool => $paragraph !== ''));
        $mail = (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject($this->fill($this->subject))
            ->greeting(rtrim($paragraphs[0] ?? '', ':'));

        foreach (array_slice($paragraphs, 1) as $paragraph) {
            $mail->line($paragraph);
        }

        return $mail->action('Ver mi postulación', $this->statusUrl);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }

    private function fill(string $text): string
    {
        $pairs = [];

        foreach ($this->variables as $name => $value) {
            $pairs['{{'.$name.'}}'] = $value;
        }

        return strtr($text, $pairs);
    }
}

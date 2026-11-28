<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * An email to a candidate in the company's words (RecruitmentSettings, or the default when it has none), as «usted» and
 * in its brand: the variables {{candidato}}, {{vacante}} and {{empresa}} filled, the first paragraph as the greeting and
 * the others as its lines, and the button to their personal link when there is one.
 */
final readonly class CandidateEmail
{
    /** @return array{subject: string, body: string} */
    public static function template(EmailTemplate $type): array
    {
        return RecruitmentSetting::query()->first()?->email_templates[$type->value] ?? RecruitmentDefaults::emailTemplates()[$type->value];
    }

    /**
     * @param  array{subject: string, body: string}  $template
     * @param  array<string, string>  $variables  by name, without braces: candidato, vacante, empresa
     */
    public static function message(CompanySummary $company, array $template, array $variables, ?string $statusUrl): MailMessage
    {
        $pairs = [];

        foreach ($variables as $name => $value) {
            $pairs['{{'.$name.'}}'] = $value;
        }

        $paragraphs = array_values(array_filter(array_map(trim(...), preg_split('/\R\s*\R/u', strtr($template['body'], $pairs)) ?: []), fn (string $paragraph): bool => $paragraph !== ''));
        $mail = (new MailMessage)->markdown('notifications::email', ['company' => $company, 'formal' => true])
            ->subject(strtr($template['subject'], $pairs))
            ->greeting(rtrim($paragraphs[0] ?? '', ':'));

        foreach (array_slice($paragraphs, 1) as $paragraph) {
            $mail->line($paragraph);
        }

        return $statusUrl === null ? $mail : $mail->action('Ver mi postulación', $statusUrl);
    }
}

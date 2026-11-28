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
 * the others as its lines, then the fixed lines of what it is about (when and where an interview is), and the button to
 * their personal link when there is one.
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
     * @param  list<string>  $details  lines the company does not write, after its text
     * @param  string  $action  the button to their personal link
     */
    public static function message(CompanySummary $company, array $template, array $variables, ?string $statusUrl, array $details = [], string $action = 'Ver mi postulación'): MailMessage
    {
        $pairs = [];

        foreach ($variables as $name => $value) {
            $pairs['{{'.$name.'}}'] = $value;
        }

        $paragraphs = array_values(array_filter(array_map(trim(...), preg_split('/\R\s*\R/u', strtr($template['body'], $pairs)) ?: []), fn (string $paragraph): bool => $paragraph !== ''));
        $mail = (new MailMessage)->markdown('notifications::email', ['company' => $company, 'formal' => true])
            ->subject(strtr($template['subject'], $pairs))
            ->greeting(rtrim($paragraphs[0] ?? '', ':'));

        foreach ([...array_slice($paragraphs, 1), ...$details] as $paragraph) {
            $mail->line($paragraph);
        }

        return $statusUrl === null ? $mail : $mail->action($action, $statusUrl);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Support\RecruitmentDefaults;
use App\Modules\Recruitment\Support\SettingsChanges;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The company changes how it recruits: the periods, the approval of offers, the AI, its privacy notice and the texts of its
 * emails. A new text of the notice is a new version: the applications that accepted the old one keep theirs. The log names
 * the fields that changed, never what they say.
 */
final readonly class UpdateRecruitmentSettings
{
    public function __construct(private EnsureRecruitmentDefaults $defaults) {}

    public function handle(SettingsChanges $changes): RecruitmentSetting
    {
        $setting = $this->defaults->handle();
        $setting->fill($changes->columns());

        if ($setting->isDirty('privacy_notice')) {
            $setting->privacy_notice_version++;
        }

        return $this->save($setting);
    }

    /**
     * @throws ValidationException when the text carries a variable other than {{candidato}}, {{vacante}} or {{empresa}}.
     */
    public function saveEmail(EmailTemplate $type, string $subject, string $body): RecruitmentSetting
    {
        $errors = array_filter(['subject' => self::unknownVariable($subject), 'body' => self::unknownVariable($body)]);

        if ($errors !== []) {
            throw ValidationException::withMessages(array_map(
                fn (string $variable): string => "La variable {{{$variable}}} no existe. Usa {{candidato}}, {{vacante}} o {{empresa}}.",
                $errors,
            ));
        }

        $setting = $this->defaults->handle();
        $setting->email_templates = [...$setting->email_templates, $type->value => ['subject' => $subject, 'body' => $body]];

        return $this->save($setting);
    }

    private static function unknownVariable(string $text): string
    {
        preg_match_all('/\{\{\s*([^}]*?)\s*\}\}/u', $text, $found);

        return array_values(array_diff($found[1], RecruitmentDefaults::VARIABLES))[0] ?? '';
    }

    private function save(RecruitmentSetting $setting): RecruitmentSetting
    {
        $fields = array_keys($setting->getDirty());
        $setting->save();
        Log::info('recruitment.settings_updated', ['fields' => array_values(array_diff($fields, ['privacy_notice_version']))]);

        return $setting;
    }
}

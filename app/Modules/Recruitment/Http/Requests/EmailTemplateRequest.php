<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The subject and the text of one email to the candidates. UpdateRecruitmentSettings refuses an unknown variable. */
final class EmailTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-recruitment-settings') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['subject' => ['required', 'string', 'max:160'], 'body' => ['required', 'string', 'max:5000']];
    }

    public function subject(): string
    {
        return $this->string('subject')->trim()->toString();
    }

    public function body(): string
    {
        return $this->string('body')->trim()->toString();
    }
}

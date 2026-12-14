<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Requests;

use App\Modules\Messaging\Contracts\WorkerInviteChannel;
use App\Modules\Organization\Data\SignupData;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Http\Middleware\GuardSignup;
use App\Modules\Organization\Support\OpenedSignupLink;
use App\Modules\Organization\Support\SignupTicket;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What a person sends from the signup form of their work center. Anyone may: there is nobody to authorize, the token is
 * the credential (GuardSignup checked it). Only the fields of the form are read; the center, the company and the state of
 * the request come from the link. Errors say what to fix, never what was written. In «usted», like the form.
 */
final class SignupFormRequest extends FormRequest
{
    /** Valid UTF-8 without control characters: the name and job title become an employee's, and those take one line. */
    private const string SINGLE_LINE = 'regex:/\A[^\x00-\x1F\x7F]*\z/u';

    private const string PICK_ONE = 'Elija una opción.';

    private const string STALE_PAGE = 'La página se abrió hace demasiado o demasiado poco. Recargue la página e inténtelo de nuevo.';

    private const string WRONG_KEYWORD = 'Esa palabra no coincide. Pídala a Recursos Humanos.';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $emailRequired = ! resolve(WorkerInviteChannel::class)->byWhatsApp($this->opened()->link->tenant_id);

        return [
            'ticket' => ['required', 'string', $this->isGoodTicket(...)],
            'keyword' => $this->opened()->link->keyword === null ? [] : ['required', 'string', $this->isTheKeyword(...)],
            'name' => ['required', 'string', 'max:150', self::SINGLE_LINE],
            'mobile' => ['nullable', 'string', 'required_without:email', $this->isMobile(...)],
            'email' => [$emailRequired ? 'required' : 'nullable', 'string', 'email:rfc', 'max:254'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'job_title' => ['nullable', 'string', 'max:120', self::SINGLE_LINE],
            'notice' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ticket.required' => self::STALE_PAGE,
            'keyword.required' => self::WRONG_KEYWORD,
            'name.required' => 'Escriba su nombre completo.',
            'name.max' => 'El nombre debe tener como máximo 150 caracteres.',
            'name.regex' => 'Escriba su nombre en una sola línea.',
            'mobile.required_without' => 'Escriba su celular o su correo.',
            'email.required' => 'Escriba su correo: por ahí le llegará su invitación.',
            'email.email' => 'Escriba un correo válido, como nombre@correo.com.',
            'email.max' => 'Escriba un correo válido, como nombre@correo.com.',
            'gender.required' => self::PICK_ONE,
            'gender.enum' => self::PICK_ONE,
            'job_title.max' => 'El puesto debe tener como máximo 120 caracteres.',
            'job_title.regex' => 'Escriba el puesto en una sola línea.',
            'notice.accepted' => 'Para enviar su solicitud, acepte el aviso de privacidad.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $mobile = trim($this->string('mobile')->toString());
        $email = mb_strtolower(trim($this->string('email')->toString()));
        $jobTitle = trim($this->string('job_title')->toString());

        $this->merge([
            'name' => trim($this->string('name')->toString()),
            'mobile' => $mobile === '' ? null : (PhoneNumber::e164($mobile) ?? $mobile),
            'email' => $email === '' ? null : $email,
            'job_title' => $jobTitle === '' ? null : $jobTitle,
        ]);
    }

    public function opened(): OpenedSignupLink
    {
        return GuardSignup::opened($this);
    }

    public function signup(): SignupData
    {
        return new SignupData(
            $this->string('name')->toString(),
            $this->enum('gender', Gender::class) ?? Gender::Other,
            $this->filled('email') ? $this->string('email')->toString() : null,
            $this->filled('mobile') ? $this->string('mobile')->toString() : null,
            $this->filled('job_title') ? $this->string('job_title')->toString() : null,
        );
    }

    /** @param  Closure(string): mixed  $fail */
    private function isGoodTicket(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! resolve(SignupTicket::class)->isValid($value, $this->opened()->link->id)) {
            $fail(self::STALE_PAGE);
        }
    }

    /** @param  Closure(string): mixed  $fail */
    private function isTheKeyword(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! hash_equals((string) $this->opened()->link->keyword, mb_strtoupper(trim($value)))) {
            $fail(self::WRONG_KEYWORD);
        }
    }

    /** @param  Closure(string): mixed  $fail */
    private function isMobile(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || PhoneNumber::e164($value) === null) {
            $fail('Escriba un celular de 10 dígitos.');
        }
    }
}

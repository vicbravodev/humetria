<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Requests;

use App\Modules\Attendance\Contracts\PairedScreens;
use App\Modules\Attendance\Data\PairedScreen;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Support\SignPages;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A step at the center's tablet after the PIN: the ticket the last answer handed out and what the step needs: to open, the
 * document (its kind and reference); to sign, the stroke, always (the tablet's level is badge, PIN and stroke), and the badge
 * and its PIN again. Only a screen paired with the center gets as far as reading them: any other, the same 404 first.
 */
final class TabletStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Any cause but a paired screen: the same 404, before what was sent is read.
        abort_if(resolve(PairedScreens::class)->current($this) === null, 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ticket' => ['required', 'string', 'max:64'],
            ...($this->routeIs('signatures.tablet.sign') ? [
                'badge' => ['required', 'string', 'max:32'],
                'pin' => ['required', 'string', 'regex:/\A\d{6}\z/'],
                'stroke' => ['required', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                    if (Stroke::fromInput($value) === null) {
                        $fail('No se pudo leer el trazo.');
                    }
                }],
            ] : [
                'kind' => ['required', 'string', 'regex:/\A'.SignPages::KIND.'\z/'],
                'reference' => ['required', 'string', 'regex:/\A'.SignPages::REFERENCE.'\z/'],
            ]),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['pin.regex' => 'El PIN son seis números.'];
    }

    /**
     * Elsewhere `kind` is «tipo de solicitud» and `reference` a plain «referencia»; here both name the document.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['kind' => 'tipo de documento', 'reference' => 'referencia del documento'];
    }

    /** The screen of the cookie; 404 for every other cause. */
    public function screen(): PairedScreen
    {
        return resolve(PairedScreens::class)->current($this) ?? abort(404);
    }

    public function ticket(): string
    {
        return $this->string('ticket')->toString();
    }

    public function kind(): string
    {
        return $this->string('kind')->toString();
    }

    public function reference(): string
    {
        return $this->string('reference')->toString();
    }

    public function badge(): string
    {
        return $this->string('badge')->toString();
    }

    public function pin(): string
    {
        return $this->string('pin')->toString();
    }

    /** The stroke, already validated. */
    public function stroke(): Stroke
    {
        return Stroke::fromInput($this->input('stroke')) ?? abort(422);
    }
}

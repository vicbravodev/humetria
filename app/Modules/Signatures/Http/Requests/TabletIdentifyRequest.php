<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Requests;

use App\Modules\Attendance\Contracts\PairedScreens;
use App\Modules\Attendance\Data\PairedScreen;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A person at the center's tablet names themselves to sign: their badge, typed (any case, with or without dashes), and their PIN
 * of six numbers. Only a screen paired with the center gets as far as reading them: any other, the same 404 first.
 */
final class TabletIdentifyRequest extends FormRequest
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
            'badge' => ['required', 'string', 'max:32'],
            'pin' => ['required', 'string', 'regex:/\A\d{6}\z/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['pin.regex' => 'El PIN son seis números.'];
    }

    /** The screen of the cookie; 404 for every other cause. */
    public function screen(): PairedScreen
    {
        return resolve(PairedScreens::class)->current($this) ?? abort(404);
    }

    public function badge(): string
    {
        return $this->string('badge')->toString();
    }

    public function pin(): string
    {
        return $this->string('pin')->toString();
    }
}

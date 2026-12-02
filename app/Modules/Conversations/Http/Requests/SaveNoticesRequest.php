<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Http\Requests;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** «Mis avisos»: email, browser and WhatsApp, each on or off; WhatsApp only with the phone it goes to, and only while it is offered. */
final class SaveNoticesRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('attend-conversations');

        return true;
    }

    /**
     * @return array<string, list<PhoneNumber|string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'boolean'],
            'browser' => ['required', 'boolean'],
            // While WhatsApp is off in this deployment the card has no switch for it: what it had stays.
            'whatsapp' => ['sometimes', 'boolean'],
            'whatsapp_phone' => ['nullable', 'required_if_accepted:whatsapp', 'string', new PhoneNumber],
        ];
    }

    /** Null when the card had no switch for it. */
    public function whatsapp(): ?bool
    {
        return $this->has('whatsapp') ? $this->boolean('whatsapp') : null;
    }

    public function phone(): ?string
    {
        return $this->filled('whatsapp_phone') ? $this->string('whatsapp_phone')->toString() : null;
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('whatsapp_phone');

        // In E.164, Mexican when it comes without a country; what is no number stays, for its rule to reject.
        if (is_string($phone)) {
            $this->merge(['whatsapp_phone' => PhoneNumber::e164($phone) ?? $phone]);
        }
    }
}

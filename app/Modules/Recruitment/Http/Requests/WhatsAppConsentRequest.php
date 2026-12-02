<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A candidate accepts or takes back the notices by WhatsApp from their personal link. Who asks is their link's cookie, read
 * by the controller: anyone may send the form, only a candidate changes anything.
 */
final class WhatsAppConsentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['consent_whatsapp' => ['required', 'boolean']];
    }

    public function given(): bool
    {
        return $this->boolean('consent_whatsapp');
    }
}

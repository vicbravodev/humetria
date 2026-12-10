<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Requests;

use App\Modules\Notifications\Enums\AppPlatform;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The token the installed app got from its phone's push service (contract docs/api/avisos.md §1): an iPhone's from APNs, as
 * hexadecimal; an Android's from FCM. Whose it is comes from the app's session, never the body.
 */
final class StoreAppPushTokenRequest extends FormRequest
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
        $ios = $this->input('platform') === AppPlatform::Ios->value;

        return [
            'platform' => ['required', 'string', Rule::enum(AppPlatform::class)],
            'token' => ['required', 'string', 'min:32', 'max:4096', $ios ? 'regex:/^[0-9a-f]+$/' : 'regex:/^[A-Za-z0-9_:\-]+$/'],
        ];
    }

    public function platform(): AppPlatform
    {
        return $this->enum('platform', AppPlatform::class) ?? AppPlatform::Ios;
    }

    public function token(): string
    {
        return $this->string('token')->toString();
    }
}

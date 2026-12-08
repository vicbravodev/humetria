<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Requests;

use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Support\SignPages;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The app signs a document of the person with the phone of its session (contract docs/api/jornada.md §5.3): which document, by
 * `kind` and `reference` (in the query when reading, in the body when beginning); to begin, the stroke (none, «No puedo
 * trazar»); to complete, the pending signature and the phone's signature of its hash. The person is the app's session.
 */
final class AppSignRequest extends FormRequest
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
        return match ($this->route()?->getName()) {
            'signatures.app.show' => [
                'kind' => ['required', 'string', 'regex:/\A'.SignPages::KIND.'\z/'],
                'reference' => ['required', 'string', 'regex:/\A'.SignPages::REFERENCE.'\z/'],
            ],
            'signatures.app.challenge' => [
                'kind' => ['required', 'string', 'regex:/\A'.SignPages::KIND.'\z/'],
                'reference' => ['required', 'string', 'regex:/\A'.SignPages::REFERENCE.'\z/'],
                'stroke' => ['nullable', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value !== null && Stroke::fromInput($value) === null) {
                        $fail('No se pudo leer el trazo.');
                    }
                }],
            ],
            default => [
                'pending' => ['required', 'uuid'],
                'signature' => ['required', 'string', 'max:200'],
            ],
        };
    }

    public function kind(): string
    {
        return $this->string('kind')->toString();
    }

    public function reference(): string
    {
        return $this->string('reference')->toString();
    }

    public function stroke(): ?Stroke
    {
        return Stroke::fromInput($this->input('stroke'));
    }

    public function pendingId(): string
    {
        return $this->string('pending')->toString();
    }

    public function signature(): string
    {
        return $this->string('signature')->toString();
    }
}

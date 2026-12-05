<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Requests;

use App\Modules\Signatures\Data\Stroke;
use Closure;

/**
 * What the signing pages of the portal and the panel read alike: the document of the address (`{kind}/{reference}`), and,
 * by route, what is sent: to begin, the stroke (or null, «No puedo trazar») and the answer the person chose; to complete,
 * the signature begun and the key's answer.
 */
trait SignsDocument
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $name = $this->route()?->getName() ?? '';

        return match (true) {
            str_ends_with($name, '.options') => [
                'stroke' => ['present', 'nullable', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value !== null && Stroke::fromInput($value) === null) {
                        $fail('No se pudo leer el trazo.');
                    }
                }],
                'answer' => ['sometimes', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_array($value) && $this->scalars($value) !== $value) {
                        $fail('La respuesta no es válida.');
                    }
                }],
            ],
            str_ends_with($name, '.store') => [
                'pending' => ['required', 'uuid'],
                'credential' => ['required', 'array'],
            ],
            default => [],
        };
    }

    public function kind(): string
    {
        $kind = $this->route('kind');

        return is_string($kind) ? $kind : abort(404);
    }

    public function reference(): string
    {
        $reference = $this->route('reference');

        return is_string($reference) ? $reference : abort(404);
    }

    public function stroke(): ?Stroke
    {
        return Stroke::fromInput($this->input('stroke'));
    }

    /**
     * @return array<string, scalar>
     */
    public function answer(): array
    {
        $answer = $this->input('answer', []);

        return is_array($answer) ? $this->scalars($answer) : [];
    }

    public function pendingId(): string
    {
        return $this->string('pending')->toString();
    }

    /**
     * @return array<mixed>
     */
    public function credential(): array
    {
        return $this->array('credential');
    }

    /**
     * @param  array<mixed>  $answer
     * @return array<string, scalar>
     */
    private function scalars(array $answer): array
    {
        return array_filter($answer, fn (mixed $value, mixed $key): bool => is_string($key) && is_scalar($value), ARRAY_FILTER_USE_BOTH);
    }
}

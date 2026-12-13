<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Actions\FindInvoice;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The folio fiscal accounting, or the owner who holds it, looks up (`POST expenses/invoices/lookup`, C-08): one that is not
 * a folio is refused on its field before anything is read, so the database never sees what is not a UUID.
 */
final class InvoiceLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('approve-expenses-accounting') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // `bail`: only a text gets to be read as a folio.
        return ['folio' => ['bail', 'required', 'string', 'max:50', function (string $attribute, string $value, Closure $fail): void {
            if (FindInvoice::uuidOf($value) === null) {
                $fail('Escribe el folio fiscal (UUID) completo, como 5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B.');
            }
        }]];
    }

    /** The folio fiscal typed, as the SAT writes it. */
    public function folioUuid(): string
    {
        return FindInvoice::uuidOf($this->string('folio')->toString()) ?? '';
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Data\RequestDraft;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Support\Pesos;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What a person asks for from their portal: an advance, its reason, a project when it has one, the days of the expense and
 * its lines, each a category and an amount typed in pesos. Whose request it is comes from the session, never from what is
 * sent.
 */
final class PortalExpenseRequest extends FormRequest
{
    /** The most lines a request takes: more is a sign of a list pasted in. */
    public const int MOST_LINES = 20;

    /** Why the request cannot be made, as "usted": the field it is said on and the words. */
    private const array REFUSALS = [
        'open_advance' => ['kind', 'Tiene un anticipo sin comprobar. Compruébelo antes de pedir otro.'],
        'category_unavailable' => ['lines', 'Uno de los conceptos ya no está disponible. Elija otro.'],
        'project_unavailable' => ['project_id', 'Ese proyecto ya no está disponible. Elija otro.'],
    ];

    /** The session of the person is the credential (RequireWorkerSession): the controller asks it who they are. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Only advances for now: a reimbursement comes with its receipts.
            'kind' => ['required', Rule::in([RequestKind::Advance->value])],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'project_id' => ['nullable', 'uuid'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'lines' => ['required', 'array', 'min:1', 'max:'.self::MOST_LINES],
            'lines.*' => ['array:category_id,amount'],
            'lines.*.category_id' => ['required', 'uuid'],
            'lines.*.amount' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                $cents = is_string($value) ? Pesos::toCents($value) : null;

                if ($cents === null || $cents <= 0) {
                    $fail('Escriba un monto mayor a cero, en pesos, como 1500.50.');
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.required' => 'Agregue al menos un concepto con su monto.',
            'lines.min' => 'Agregue al menos un concepto con su monto.',
            'lines.max' => 'Una solicitud lleva a lo más '.self::MOST_LINES.' conceptos.',
            'lines.*.category_id.required' => 'Elija la categoría de este concepto.',
            'lines.*.amount.required' => 'Escriba un monto mayor a cero, en pesos, como 1500.50.',
        ];
    }

    public function draft(string $employeeId): RequestDraft
    {
        $lines = [];

        foreach ($this->array('lines') as $line) {
            $line = is_array($line) ? $line : [];
            $lines[] = new LineDraft(
                is_string($line['category_id'] ?? null) ? $line['category_id'] : '',
                is_string($line['amount'] ?? null) ? Pesos::toCents($line['amount']) ?? 0 : 0,
            );
        }

        $project = $this->string('project_id')->toString();

        return new RequestDraft(
            $employeeId,
            RequestKind::Advance,
            $this->string('reason')->toString(),
            $project === '' ? null : $project,
            CarbonImmutable::parse($this->string('starts_on')->toString()),
            CarbonImmutable::parse($this->string('ends_on')->toString()),
            $lines,
        );
    }

    /**
     * A refusal as the error of its field; one with no words of its own goes to the reason.
     */
    public static function refusal(RequestRefused $refused): ValidationException
    {
        [$field, $message] = self::REFUSALS[$refused->reason] ?? ['reason', 'No fue posible registrar su solicitud. Avise a Recursos Humanos.'];

        return ValidationException::withMessages([$field => $message]);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Data\DraftChanges;
use App\Modules\Expenses\Support\Pesos;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * What the person changes of an expense they keep to ask for later (`POST pending/{id}`, plan §6): only what is sent
 * changes. A description or a reason sent blank is taken off; its receipt goes by DraftReceiptRequest.
 */
final class DraftUpdateRequest extends FormRequest
{
    /** The session of the person is the credential (`worker.app`): the controller asks it who. */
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
            'amount' => ['sometimes', PortalExpenseRequest::amountRule()],
            'category_id' => ['sometimes', 'uuid'],
            'spent_on' => ['sometimes', 'date_format:Y-m-d'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'overrun_reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function changes(): DraftChanges
    {
        return new DraftChanges(
            amountCents: $this->has('amount') ? Pesos::toCents($this->string('amount')->toString()) : null,
            categoryId: $this->has('category_id') ? $this->string('category_id')->toString() : null,
            spentOn: $this->has('spent_on') ? CarbonImmutable::parse($this->string('spent_on')->toString()) : null,
            description: $this->has('description') ? $this->string('description')->toString() : null,
            overrunReason: $this->has('overrun_reason') ? $this->string('overrun_reason')->toString() : null,
        );
    }

    protected function failedValidation(Validator $validator): void
    {
        throw DraftRefusals::invalid($validator);
    }
}

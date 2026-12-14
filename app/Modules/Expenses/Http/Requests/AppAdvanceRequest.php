<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Data\RequestDraft;
use App\Modules\Expenses\Enums\RequestKind;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An advance the person asks for from the app («Pedir anticipo», plan §8, P12): the same fields and rules as the portal's
 * form (PortalExpenseRequest), as JSON: its reason, a project when it has one, the days of the expense and what they
 * estimate, each a category and an amount in pesos, with why it goes past the policy. Whose advance it is comes from the
 * session, never from what is sent.
 */
final class AppAdvanceRequest extends FormRequest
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
        return PortalExpenseRequest::rulesFor($this, PortalExpenseRequest::MOST_LINES);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return PortalExpenseRequest::messagesFor(PortalExpenseRequest::MOST_LINES);
    }

    public function draft(string $employeeId): RequestDraft
    {
        return PortalExpenseRequest::draftOf($this, $employeeId);
    }

    /** Only an advance: a reimbursement is asked for with what the person keeps (SendReimbursementRequest). */
    protected function prepareForValidation(): void
    {
        $this->merge(['kind' => RequestKind::Advance->value]);
    }

    /** The app reads what is wrong by field (DraftRefusals). */
    protected function failedValidation(Validator $validator): void
    {
        throw DraftRefusals::invalid($validator);
    }
}

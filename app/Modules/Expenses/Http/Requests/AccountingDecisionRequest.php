<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Someone of accounting, or the owner in its place, releases or rejects a whole advance. Rejecting needs its reason, since
 * the person reads it. Whoever asked for it is refused by the action itself (AccountingStep).
 */
final class AccountingDecisionRequest extends FormRequest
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
        return $this->routeIs('tenant.expenses.requests.reject') ? ['reason' => ['required', 'string', 'min:5', 'max:500']] : [];
    }

    /** The user who decides. */
    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;

/**
 * The company's rule on open advances (diseño §5.1): where it blocks another, a person with an advance still open (waiting,
 * being proven or to return) asks for no other until it is resolved. SubmitRequest refuses it; the app says it before.
 */
final class OpenAdvances
{
    public static function block(string $employeeId): bool
    {
        return ExpenseSetting::forCurrent()->block_open_advances
            && ExpenseRequest::query()->where('employee_id', $employeeId)->where('kind', RequestKind::Advance)->whereIn('status', RequestStatus::open())->exists();
    }
}

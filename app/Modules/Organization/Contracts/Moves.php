<?php

declare(strict_types=1);

namespace App\Modules\Organization\Contracts;

use App\Modules\Organization\Data\PositionChangeData;
use Illuminate\Validation\ValidationException;

/**
 * Moves a person of the company to another position: job title, grade, area or work center. Their name, contact and
 * manager stay as they are.
 */
interface Moves
{
    /**
     * A null field of the data leaves the current value. A person who is not of the company, or no longer works here, is
     * refused on `employeeId`; a work center that is not one in use of the company, on `workCenterId`.
     *
     * @throws ValidationException
     */
    public function move(PositionChangeData $data): void;
}

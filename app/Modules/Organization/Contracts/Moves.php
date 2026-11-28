<?php

declare(strict_types=1);

namespace App\Modules\Organization\Contracts;

use App\Modules\Organization\Data\PositionChangeData;
use Illuminate\Validation\ValidationException;

/**
 * Moves a person of the company to another position: job title, grade, area or work center, and their manager when the
 * move names one. Their name and contact stay as they are.
 */
interface Moves
{
    /**
     * A null field of the data leaves the current value. A person who is not of the company, or no longer works here, is
     * refused on `employeeId`; a work center that is not one in use of the company, on `workCenterId`; a manager who left, is not
     * of the company or reports to the person, on `managerId`. A refusal changes nothing.
     *
     * @throws ValidationException
     */
    public function move(PositionChangeData $data): void;
}

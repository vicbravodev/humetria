<?php

declare(strict_types=1);

namespace App\Modules\Organization\Contracts;

use App\Modules\Organization\Data\HireOutcome;
use App\Modules\Organization\Data\NewHireData;
use Illuminate\Validation\ValidationException;

/**
 * Brings a person into the company from what another module already knows of them (an accepted candidate), without
 * capturing their data again.
 */
interface Hires
{
    /**
     * `hired` with the new person's id; `rehired` with the id of the person who had left with that email, back at work
     * in the new position and with the new hire date (their recorded seniority stays); `email_taken`, with their id, when
     * someone who works here has that email; `no_seats` when the plan has no seat left, and then nothing changes. A work
     * center that is not one in use of the company is refused on `workCenterId`; a manager who is not an active person
     * of the company, on `managerId`. With `rehireEmployeeId` the email finds nobody: that person comes back if they left
     * (`rehired`), `already_employed` if they work here, `unknown_employee` if the company has no such person; the last two
     * change nothing.
     *
     * @throws ValidationException
     */
    public function hire(NewHireData $data): HireOutcome;
}

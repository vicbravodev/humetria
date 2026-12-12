<?php

declare(strict_types=1);

namespace App\Modules\Organization\Contracts;

/**
 * How the requests by link stand in the current company, by their counts: for Humi and the header of Empleados.
 */
interface SignupInbox
{
    /** The requests that wait for RH, as the page of Solicitudes de alta opens (one sent twice waits apart, in Repetidas). */
    public function waiting(): int;

    /** The links that take requests now: open and not expired. */
    public function openLinks(): int;
}

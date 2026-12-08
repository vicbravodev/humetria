<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Contracts;

use App\Modules\WorkerAccess\Data\PortalFrameData;
use App\Modules\WorkerAccess\Data\PortalLinks;
use App\Modules\WorkerAccess\Data\WorkerIdentity;

/**
 * The frame of the person's portal pages: the addresses of the bar at their foot (Inicio, Mi semana, Pendientes, Cuenta) and,
 * for the person of the session, what waits for them across their tools, which the bar counts on «Pendientes».
 */
interface PortalFrame
{
    /**
     * The addresses of the bar, the same for whoever opens it: no person, no count. Inicio is Marcar where the company keeps
     * the registro de jornada, and Mi semana is there only then.
     */
    public function links(): PortalLinks;

    /** The bar for the person of the session, with their tools in the start's order and how many things wait in them. */
    public function for(WorkerIdentity $person): PortalFrameData;
}

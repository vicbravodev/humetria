<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Signatures\Data\Signer;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;

/**
 * «Acuerdo por firmar» in the person's start and in Pendientes while the agreement on the electronic record (criterio 5.1) waits
 * for them, as AgreementSignableSource asks it: at Marcar, where it is read and signed before the first mark.
 */
final readonly class AgreementWorkerSection implements WorkerSection
{
    public function __construct(private Companies $companies, private AgreementSignableSource $agreement) {}

    public function for(WorkerIdentity $person): ?WorkerSectionLink
    {
        if ($this->agreement->pendingFor(Signer::person($person->employeeId)) === []) {
            return null;
        }

        return new WorkerSectionLink('agreement', 'Acuerdo por firmar', 'Léalo y fírmelo antes de marcar', route('attendance.device.punch.show', $this->companies->current()->slug), 1);
    }
}

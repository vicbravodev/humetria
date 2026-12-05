<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Controllers;

use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\ActaPrint;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use Illuminate\Contracts\View\View;

/**
 * The person signs a document in their pages: read it, draw the signature, confirm with their key. Their actas are theirs
 * to see and print; anybody else's does not exist.
 */
final readonly class PortalSignController
{
    /** The person's own acta, printed (audited, with no user). */
    public function print(string $tenant, string $acta, WorkerSession $session, ActaPrint $print): View
    {
        $person = $session->current() ?? abort(404);
        $found = Signature::query()->where('signer_employee_id', $person->employeeId)->find($acta) ?? abort(404);

        return $print->view($found, null);
    }
}

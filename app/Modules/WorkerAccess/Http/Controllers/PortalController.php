<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers;

use App\Modules\WorkerAccess\Contracts\PortalFrame;
use App\Modules\WorkerAccess\Support\KeyAllowance;
use App\Modules\WorkerAccess\Support\OpenSession;
use App\Modules\WorkerAccess\Support\ProofSteps;
use App\Modules\WorkerAccess\Support\WorkerSessionStore;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

/**
 * The person's «Pendientes» and «Cuenta», pages of their own behind their session (RequireWorkerSession): what waits for them
 * across their tools; and who entered, their notices, a key for this device, the phone's key to mark without a connection and
 * «Salir». Their weeks are the tab Mi semana, never a link of Cuenta.
 */
final readonly class PortalController
{
    public function __construct(private WorkerSessionStore $sessions, private PortalFrame $frame) {}

    public function pending(string $tenant): Response
    {
        $session = $this->session();

        return Inertia::render('worker-access/pending', [
            'company' => $session->identity->companyName,
            'slug' => $tenant,
            'frame' => $this->frame->for($session->identity),
        ]);
    }

    public function account(string $tenant, ProofSteps $steps): Response
    {
        $session = $this->session();
        $keys = KeyAllowance::inUse($session->identity->employeeId);
        $frame = $this->frame->for($session->identity);

        return Inertia::render('worker-access/account', [
            'company' => $session->identity->companyName,
            'name' => $session->identity->personName,
            'slug' => $tenant,
            'frame' => $frame,
            'keyUrl' => KeyAllowance::refusal($session, $keys) === null ? route('worker.key.show', $tenant) : null,
            'hasKey' => $keys > 0,
            // The device key of the app (plan B of the offline marks) only serves to mark: where Mi semana is, the company marks.
            'deviceKey' => $frame->links->weekUrl !== null ? [
                'optionsUrl' => route('worker.device-key.options', $tenant),
                'storeUrl' => route('worker.device-key.store', $tenant),
                'proof' => $steps->for($session, $tenant),
            ] : null,
            'leaveUrl' => route('worker.leave', $tenant),
        ]);
    }

    /** RequireWorkerSession let the request in: the session is open. */
    private function session(): OpenSession
    {
        return $this->sessions->open() ?? throw new LogicException('A page of the portal without the person\'s session.');
    }
}

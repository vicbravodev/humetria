<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Actions\OpenAccessLink;
use App\Modules\WorkerAccess\Actions\RequestAccessLink;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Enums\LinkKind;
use App\Modules\WorkerAccess\Http\Requests\RequestLinkRequest;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use App\Modules\WorkerAccess\Support\AccessQr;
use App\Modules\WorkerAccess\Support\PortalPeople;
use App\Modules\WorkerAccess\Support\WorkerDestination;
use App\Modules\WorkerAccess\Support\WorkerSections;
use App\Modules\WorkerAccess\Support\WorkerSessionStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One-time links: a person asks for one by email (the answer is always the same), opens it (a «Continuar» that spends nothing,
 * since mail filters open links ahead of the person) and spends it (a session opens). A link that does not work shows one
 * screen, whatever the cause.
 */
final readonly class AccessLinkController
{
    public function __construct(private Companies $companies, private PortalPeople $people, private WorkerSections $sections) {}

    public function request(RequestLinkRequest $request, RequestAccessLink $ask): JsonResponse
    {
        $ask->handle($request->email());

        return response()->json(['requested' => true])->header('Cache-Control', 'no-store, private');
    }

    public function show(string $tenant, string $token): Response
    {
        $link = $this->opening($token);
        $code = $link?->kind === LinkKind::Issued ? $link->code() : null;

        return Inertia::render('worker-access/link', [
            'company' => $this->companies->current()->tradeName,
            // The token stays in the address only: «Continuar» posts to the page's own address.
            'opens' => $link !== null,
            // The link RH issued is the person's first use (a key comes first); it names nobody before it is spent.
            'firstUse' => $link?->kind === LinkKind::Issued,
            // The third of its steps: their documents when they are joining (their «Mi ingreso» leads their start), else their first entry.
            'firstStep' => $link?->kind === LinkKind::Issued && $this->joining($link->employee_id) ? 'onboarding' : 'attendance',
            // The short code of the link RH issued, for whoever opens it here instead of in the app: WhatsApp cannot carry it (Meta
            // takes a code to type only in an authentication template). The same credential as the address, shown only to its holder.
            'appCode' => $code,
            // The same code as a QR, for whoever opened the invitation on a computer: the app's «Escanear invitación» reads it.
            // The code, not the address: the token stays in the address only.
            'appQr' => $code === null ? null : AccessQr::dataUri($code),
            'homeUrl' => route('worker.home', $tenant),
        ]);
    }

    public function open(string $tenant, string $token, OpenAccessLink $open, WorkerSessionStore $sessions, WorkerDestination $destination): RedirectResponse
    {
        $link = $open->handle($token);

        if ($link === null) {
            return redirect()->route('worker.link.show', [$tenant, $token]);
        }

        $sessions->start($link->employee_id, $link->kind->entry());
        Log::info('worker_access.entered', ['employee_id' => $link->employee_id, 'via' => $link->kind->entry()->value]);

        // A link RH issued is for registering a key first (the page they were going to waits for that); one the person asked
        // for goes straight to that page, or to their start.
        return $link->kind === LinkKind::Issued ? redirect()->route('worker.key.show', $tenant) : redirect()->to($destination->pull($tenant));
    }

    /** Whether the person's start offers them «Mi ingreso», wherever it goes in it: a file of theirs waits for them. */
    private function joining(string $employeeId): bool
    {
        $person = $this->people->find($employeeId);
        $company = $this->companies->current();

        if ($person === null) {
            return false;
        }

        $sections = $this->sections->for(new WorkerIdentity($company->id, $person->id, $company->tradeName, $person->name));

        return array_any($sections, fn ($section): bool => $section->key === 'onboarding');
    }

    /** The link when it would still open, without spending it: the same rule as OpenAccessLink. */
    private function opening(string $token): ?WorkerAccessLink
    {
        $link = WorkerAccessLink::findPending($token);
        $person = $link === null ? null : $this->people->find($link->employee_id);

        return $person !== null && $person->active ? $link : null;
    }
}

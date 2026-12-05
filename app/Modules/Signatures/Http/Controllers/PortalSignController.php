<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Controllers;

use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Http\Requests\PortalSignRequest;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\ActaPrint;
use App\Modules\Signatures\Support\SignPages;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The person signs a document in their pages: read it, draw the signature, confirm with their key. Without a key in use
 * there is no pad: the way to create one and, when the module allows it, the confirmation without a signature. Their actas
 * are theirs to see and print; anybody else's does not exist.
 */
final readonly class PortalSignController
{
    public function show(PortalSignRequest $request, string $tenant, WorkerCredentials $credentials): Response
    {
        [$kind, $reference, $person] = [$request->kind(), $request->reference(), $request->person()];
        $at = ['tenant' => $tenant, 'kind' => $kind, 'reference' => $reference];
        $page = SignPages::page($kind, $reference, $request->signer(), fn (string $acta): string => route('signatures.portal.print', [$tenant, $acta]), route('worker.home', $tenant));
        $hasKey = ($credentials->countsByEmployee([$person->employeeId])[$person->employeeId] ?? null)?->active > 0;
        // Reading without signing is the person's choice only without a key, and only where the module allows it.
        $unsigned = $hasKey || $page['document'] === null ? null : SignPages::find($kind, $reference, $request->signer())?->unsignedUrl;

        return Inertia::render('signatures/portal-sign', [
            ...$page,
            'company' => $person->companyName,
            'hasKey' => $hasKey,
            'unsignedUrl' => $unsigned,
            'keyUrl' => route('worker.key.show', $tenant),
            'urls' => ['options' => route('signatures.portal.options', $at), 'store' => route('signatures.portal.store', $at)],
        ]);
    }

    public function options(PortalSignRequest $request, DocumentSignatures $signatures): JsonResponse
    {
        [$kind, $reference, $signer] = [$request->kind(), $request->reference(), $request->signer()];
        $document = SignPages::find($kind, $reference, $signer, $request->answer()) ?? abort(404);

        // Only a stroke on a document signed without one is the stroke's error; any other failure stays what it is.
        if ($request->stroke() !== null && ! $document->withStroke) {
            return response()->json(['message' => 'Este documento se firma sin trazo.', 'errors' => ['stroke' => ['Este documento se firma sin trazo.']]], 422);
        }

        $pending = $signatures->beginWithWorkerKey($document, $request->person()->employeeId, $request->stroke());

        SignPages::remember($pending->id, $kind, $reference, $signer);

        return response()->json(['pending' => $pending->id, 'options' => $pending->options])->header('Cache-Control', 'no-store, private');
    }

    public function store(PortalSignRequest $request, string $tenant, DocumentSignatures $signatures): JsonResponse
    {
        [$kind, $reference] = [$request->kind(), $request->reference()];
        $show = route('signatures.portal.show', ['tenant' => $tenant, 'kind' => $kind, 'reference' => $reference]);

        return SignPages::complete($signatures, $request->pendingId(), $request->credential(), $kind, $reference, $request->signer(), $show);
    }

    /** The person's own acta, printed (audited, with no user). */
    public function print(string $tenant, string $acta, WorkerSession $session, ActaPrint $print): View
    {
        $person = $session->current() ?? abort(404);
        $found = Signature::query()->where('signer_employee_id', $person->employeeId)->find($acta) ?? abort(404);

        return $print->view($found, null);
    }
}

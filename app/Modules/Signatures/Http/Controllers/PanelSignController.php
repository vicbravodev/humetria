<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Controllers;

use App\Models\User;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Http\Requests\PanelSignRequest;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\ActaPrint;
use App\Modules\Signatures\Support\SignPages;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An account signs a document in the panel (the Comisión, whoever declares): read it, draw the signature, confirm with the
 * account's passkey. An account without one is sent to create it in Seguridad: a password is not a signature. Signed, the
 * same page shows the acta's date, method and folio.
 */
final readonly class PanelSignController
{
    public function show(PanelSignRequest $request, mixed $tenant): Response
    {
        [$kind, $reference] = [$request->kind(), $request->reference()];
        $at = ['tenant' => $tenant, 'kind' => $kind, 'reference' => $reference];

        return Inertia::render('signatures/panel-sign', [
            ...SignPages::page($kind, $reference, $request->signer(), fn (string $acta): string => route('tenant.signatures.print', [$tenant, $acta]), route('tenant.dashboard', $tenant)),
            'hasKey' => $request->account()->hasPasskeysEnabled(),
            'securityUrl' => route('security.edit'),
            'urls' => ['options' => route('tenant.signatures.options', $at), 'store' => route('tenant.signatures.store', $at)],
        ]);
    }

    public function options(PanelSignRequest $request, DocumentSignatures $signatures): JsonResponse
    {
        [$kind, $reference, $signer] = [$request->kind(), $request->reference(), $request->signer()];
        $document = SignPages::find($kind, $reference, $signer, $request->answer()) ?? abort(404);

        // Only a stroke on a document signed without one is the stroke's error; any other failure stays what it is.
        if ($request->stroke() !== null && ! $document->withStroke) {
            return response()->json(['message' => 'Este documento se firma sin trazo.', 'errors' => ['stroke' => ['Este documento se firma sin trazo.']]], 422);
        }

        $pending = $signatures->beginWithAccountKey($document, $request->account()->id, $request->stroke());

        if ($pending === null) {
            return response()->json(['reason' => 'no_key'], 409);
        }

        SignPages::remember($pending->id, $kind, $reference, $signer);

        return response()->json(['pending' => $pending->id, 'options' => $pending->options])->header('Cache-Control', 'no-store, private');
    }

    public function store(PanelSignRequest $request, mixed $tenant, DocumentSignatures $signatures): JsonResponse
    {
        [$kind, $reference] = [$request->kind(), $request->reference()];

        return SignPages::complete($signatures, $request->pendingId(), $request->credential(), $kind, $reference, $request->signer(), route('tenant.signatures.show', ['tenant' => $tenant, 'kind' => $kind, 'reference' => $reference]));
    }

    /**
     * The acta printed: the account's own, or one of the module's with its permission (RH, the Comisión) that the module lets
     * the account see (the Comisión only its centers: 404 otherwise, as the module's pages answer). Audited.
     */
    public function print(mixed $tenant, string $acta, ActaPrint $print, #[CurrentUser] User $user): View
    {
        $found = Signature::query()->find($acta) ?? abort(404);

        if ($found->signer_user_id !== $user->id) {
            $source = SignPages::source($found->kind);
            abort_unless(Gate::allows($source->ability()), 403);
            abort_unless($source->mayPrint($found->kind, $found->reference, $user->id), 404);
        }

        return $print->view($found, $user);
    }
}

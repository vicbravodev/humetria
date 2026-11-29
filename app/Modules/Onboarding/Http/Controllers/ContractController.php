<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Controllers;

use App\Actions\RecordAudit;
use App\Modules\Onboarding\Actions\FillContract;
use App\Modules\Onboarding\Actions\RequestContractAcknowledgement;
use App\Modules\Onboarding\Http\Requests\AcknowledgementAskRequest;
use App\Modules\Onboarding\Http\Requests\ContractRequest;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\ContractPage;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Contrato»: a file's contract of art. 25 LFT, to print once it has its ten fractions (and, until then, which one is
 * missing), and «Completar contrato» for what RH writes on it. Whoever reviews the documents; another company's is a 404.
 */
final readonly class ContractController
{
    /** It shows the person's CURP, RFC, address and beneficiaries: opening it stays in the audit trail, as a document does. */
    public function show(mixed $tenant, string $file, ContractPage $page, RecordAudit $audit): Response
    {
        $found = OnboardingFile::query()->findOrFail($file);
        $audit->handle('onboarding.contract_viewed', $found);

        return Inertia::render('onboarding/contract-print', $page->for($found, route('tenant.onboarding.contract.request', [$tenant, $found->id])));
    }

    /** «Pedir el acuse en su portal». */
    public function request(AcknowledgementAskRequest $request, mixed $tenant, RequestContractAcknowledgement $ask): RedirectResponse
    {
        $file = $request->onboardingFile();
        $ask->handle($file);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Le pedimos el acuse por correo.']);

        return to_route('tenant.onboarding.contract.show', [$tenant, $file->id]);
    }

    public function update(ContractRequest $request, mixed $tenant, FillContract $fill): RedirectResponse
    {
        $file = $request->onboardingFile();
        $fill->handle($file, $request->terms());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contrato actualizado.']);

        return to_route('tenant.onboarding.contract.show', [$tenant, $file->id]);
    }
}

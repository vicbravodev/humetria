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
use App\Modules\Onboarding\Support\ContractSheet;
use App\Support\PrintedDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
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

        return Inertia::render('onboarding/contract-print', [
            ...$page->for($found, route('tenant.onboarding.contract.request', [$tenant, $found->id]), fn (string $acta): string => route('tenant.signatures.print', [$tenant, $acta])),
            'printUrl' => route('tenant.onboarding.contract.print', [$tenant, $found->id]),
        ]);
    }

    /**
     * The contract as its printed document, its text exactly as the server writes it, only once it has its ten fractions. It
     * names who signs it, never who printed it: the record behind the folio says that.
     */
    public function print(mixed $tenant, string $file, ContractSheet $sheet, RecordAudit $audit, PrintedDocument $document): View
    {
        $found = OnboardingFile::query()->findOrFail($file);
        $draft = $sheet->for($found);
        abort_unless($draft->printable(), 404);
        $entry = $audit->handle('onboarding.contract_printed', $found);
        Log::info('onboarding.contract_printed', ['file_id' => $found->id]);

        return view('onboarding.contract-print', ['contract' => $draft->text(), 'worker' => $draft->worker, 'sheet' => $document->sheet('ING', $entry, $draft->worker, null)]);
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

<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Controllers;

use App\Modules\Onboarding\Actions\FillContract;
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
    public function show(mixed $tenant, string $file, ContractPage $page): Response
    {
        return Inertia::render('onboarding/contract-print', $page->for(OnboardingFile::query()->findOrFail($file)));
    }

    public function update(ContractRequest $request, mixed $tenant, FillContract $fill): RedirectResponse
    {
        $file = $request->onboardingFile();
        $fill->handle($file, $request->terms());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contrato actualizado.']);

        return to_route('tenant.onboarding.contract.show', [$tenant, $file->id]);
    }
}

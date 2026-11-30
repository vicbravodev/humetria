<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Controllers\Portal;

use App\Modules\Onboarding\Actions\SaveBeneficiaries;
use App\Modules\Onboarding\Actions\SaveIdentityData;
use App\Modules\Onboarding\Actions\UploadOnboardingDocument;
use App\Modules\Onboarding\Http\Requests\PortalDataRequest;
use App\Modules\Onboarding\Http\Requests\PortalDocumentRequest;
use App\Modules\Onboarding\Support\PortalOnboarding;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Mi ingreso» in the person's portal, in usted: their documents and their data for the contract, while their file is not
 * complete (then a 404). The session says who they are; a document of anyone else is a 404.
 */
final readonly class MyOnboardingController
{
    public function __construct(private WorkerSession $session) {}

    public function show(string $tenant, PortalOnboarding $page): Response
    {
        $person = $this->session->current() ?? abort(404);
        $file = PortalOnboarding::openFile($person->employeeId) ?? abort(404);

        return Inertia::render('onboarding/portal/mine', $page->page($person, $file, $tenant));
    }

    public function upload(PortalDocumentRequest $request, string $tenant, UploadOnboardingDocument $upload): RedirectResponse
    {
        $file = $request->upload();
        $upload->handle($request->document(), $file, $file->getClientOriginalName());

        return $this->back($tenant, 'Recibimos su documento. Recursos Humanos lo revisará.');
    }

    public function update(PortalDataRequest $request, string $tenant, SaveIdentityData $identity, SaveBeneficiaries $beneficiaries): RedirectResponse
    {
        $file = $request->onboardingFile();
        DB::transaction(function () use ($request, $file, $identity, $beneficiaries): void {
            $identity->handle($file, $request->documents(), $request->genderConfirmed(), $request->maritalStatus(), $request->text('nationality'), $request->text('address'));
            $beneficiaries->handle($file, $request->beneficiaries());
        });

        return $this->back($tenant, 'Guardamos sus datos.');
    }

    private function back(string $tenant, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('portal.onboarding.show', $tenant);
    }
}

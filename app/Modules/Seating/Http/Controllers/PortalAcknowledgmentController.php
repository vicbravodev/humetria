<?php

declare(strict_types=1);

namespace App\Modules\Seating\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Seating\Actions\AcknowledgeRisks;
use App\Modules\Seating\Support\PortalAssessment;
use App\Modules\Seating\Support\RisksSignableSource;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The result of the person's assessment on a page of its own (finding 34), and their acknowledgment that they were informed
 * of its risks and measures: signed with a stroke and their key (spec «Firma por documento» §7), or, without a key, a
 * confirmation without a signature. Both take a recent proof. A person with nothing signed is a 404 that says nothing more.
 */
final class PortalAcknowledgmentController extends Controller
{
    public function show(string $tenant, WorkerSession $session, WorkerCredentials $credentials): Response
    {
        $person = $session->current() ?? abort(404);
        $assessment = new PortalAssessment($person->employeeId);
        $toConfirm = $assessment->toConfirm();
        $acknowledgedOn = $assessment->acknowledgedOn();
        abort_if($toConfirm === null && $acknowledgedOn === null, 404);
        $acta = $assessment->actaId();

        return Inertia::render('seating/portal-acknowledgment', [
            'slug' => $tenant,
            'company' => $person->companyName,
            'acknowledgment' => $toConfirm,
            'acknowledgedOn' => $acknowledgedOn,
            'hasKey' => ($credentials->countsByEmployee([$person->employeeId])[$person->employeeId] ?? null)?->active > 0,
            'signUrl' => $toConfirm === null ? null : route('signatures.portal.show', ['tenant' => $tenant, 'kind' => RisksSignableSource::KIND, 'reference' => $toConfirm['assessmentId']]),
            'actaUrl' => $acta === null ? null : route('signatures.portal.print', [$tenant, $acta]),
        ]);
    }

    public function store(string $tenant, WorkerSession $session, AcknowledgeRisks $acknowledge): RedirectResponse
    {
        $person = $session->current() ?? abort(404);

        $acknowledge->handle($person->employeeId);

        return to_route('portal.seating.acknowledgment', $tenant);
    }
}

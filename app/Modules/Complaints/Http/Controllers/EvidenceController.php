<?php

declare(strict_types=1);

namespace App\Modules\Complaints\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Complaints\Actions\RecordEvidenceExport;
use App\Modules\Complaints\Actions\RecordEvidenceView;
use App\Modules\Complaints\Support\EvidencePages;
use App\Support\PrintedDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The evidence of the mechanism for an inspection (NOM-035 10.2), on screen and as its printed document: how the channel is set up, never a case. */
final class EvidenceController extends Controller
{
    public function show(mixed $tenant, EvidencePages $pages, RecordEvidenceView $view): Response
    {
        Gate::authorize('manage-complaint-channel');
        $view->handle();

        return Inertia::render('complaints/evidence', [...$pages->show(), 'printUrl' => route('tenant.complaints.evidence.print', $tenant)]);
    }

    /** It is shown to inspectors, so each printing is on record; it names no person, not even who printed it. */
    public function print(EvidencePages $pages, RecordEvidenceExport $export, PrintedDocument $document): View
    {
        Gate::authorize('manage-complaint-channel');
        $entry = $export->handle();

        return view('complaints.evidence-print', [...$pages->show(), 'sheet' => $document->sheet('QUE', $entry, 'Canal de quejas y denuncias', null)]);
    }
}

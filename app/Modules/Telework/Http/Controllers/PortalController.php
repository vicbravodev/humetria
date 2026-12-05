<?php

declare(strict_types=1);

namespace App\Modules\Telework\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Telework\Data\PendingChecklist;
use App\Modules\Telework\Data\PendingDocument;
use App\Modules\Telework\Data\PendingEquipment;
use App\Modules\Telework\Data\PendingPhotoRequest;
use App\Modules\Telework\Data\PendingVisit;
use App\Modules\Telework\Support\DocumentSignableSource;
use App\Modules\Telework\Support\PortalPending;
use App\Modules\Telework\Support\SessionPortal;
use App\Modules\Telework\Support\VisitSignableSource;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The telework section of the person (`me/{slug}/telework`), in their session.
 */
final class PortalController extends Controller
{
    /** The telework section of the person of the session: what waits for them and what they sent. */
    public function section(string $tenant, SessionPortal $portals, PortalPending $pending, WorkerCredentials $credentials): Response
    {
        $portal = $portals->current() ?? abort(404);
        $items = $pending->for($portal);
        $sign = fn (string $kind, string $reference): string => route('signatures.portal.show', ['tenant' => $tenant, 'kind' => $kind, 'reference' => $reference]);
        $row = fn (PendingChecklist $item): array => ['id' => $item->id, 'workplace' => $item->workplace, 'section' => $item->section, 'label' => $item->label];

        return Inertia::render('telework/portal-section', [
            'slug' => $tenant,
            'company' => $portal->company,
            'canNotify' => $portal->teleworkerId !== null,
            // With a key in use, what is confirmed here is signed (spec «Firma por documento» §7); without one, confirmed as before.
            'hasKey' => ($credentials->countsByEmployee([$portal->employeeId])[$portal->employeeId] ?? null)?->active > 0,
            // Each row names the fields of its DTO, which has exactly those (a visit and a document also where they are signed): sending the DTOs
            // would send the same JSON.
            'pending' => [
                'checklists' => array_map($row, $items->checklists), // @pest-mutate-ignore: UnwrapArrayMap
                'sent' => array_map($row, $items->sent), // @pest-mutate-ignore: UnwrapArrayMap
                'photos' => array_map(fn (PendingPhotoRequest $item): array => ['id' => $item->id, 'workplace' => $item->workplace, 'note' => $item->note], $items->photos), // @pest-mutate-ignore: UnwrapArrayMap
                'visits' => array_map(fn (PendingVisit $item): array => ['id' => $item->id, 'workplace' => $item->workplace, 'signUrl' => $sign(VisitSignableSource::KIND, $item->id)], $items->visits), // @pest-mutate-ignore: UnwrapArrayMap
                'documents' => array_map(fn (PendingDocument $item): array => ['id' => $item->id, 'title' => $item->title, 'publishedOn' => $item->publishedOn, 'signUrl' => $sign(DocumentSignableSource::KIND, $item->id)], $items->documents), // @pest-mutate-ignore: UnwrapArrayMap
                'equipment' => array_map(fn (PendingEquipment $item): array => ['id' => $item->id, 'title' => $item->title, 'kind' => $item->kind, 'deliveredOn' => $item->deliveredOn], $items->equipment), // @pest-mutate-ignore: UnwrapArrayMap
            ],
        ]);
    }
}

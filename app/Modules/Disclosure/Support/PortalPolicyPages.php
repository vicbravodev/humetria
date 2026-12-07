<?php

declare(strict_types=1);

namespace App\Modules\Disclosure\Support;

use App\Modules\Disclosure\Models\Acknowledgment;
use App\Modules\Disclosure\Models\Document;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use App\Modules\WorkerAccess\Data\WorkerIdentity;

/**
 * What a person's policy page receives: the version in force in their work center, with the company name in place, and
 * where their own confirmation stands: while pending, where to sign it (spec «Firma por documento» §7) and whether they have a
 * key (without one, they may still confirm without a signature); signed, where their acta is. Nothing about anyone else.
 */
final readonly class PortalPolicyPages
{
    public function __construct(private Roster $roster, private PolicyStanding $standing, private WorkCenters $workCenters, private WorkerCredentials $credentials) {}

    /**
     * @return array<string, mixed>
     */
    public function show(WorkerIdentity $person, string $slug): array
    {
        // A hire the Roster cannot place yet (no center, no gender) has no policy in force: the page says there is none.
        $center = $this->roster->find($person->employeeId)?->workCenterId;
        $fact = $center === null ? null : $this->standing->inForce([$center])[$center] ?? null;
        $document = $fact === null ? null : Document::query()->find($fact->documentId);
        $ack = $fact === null ? null : Acknowledgment::query()->where('document_id', $fact->documentId)->where('employee_id', $person->employeeId)->first();
        $pending = $document !== null && $ack !== null && $ack->acknowledged_at === null;

        return [
            'slug' => $slug,
            'company' => $person->companyName,
            'name' => $person->personName,
            'hasKey' => ($this->credentials->countsByEmployee([$person->employeeId])[$person->employeeId] ?? null)?->active > 0,
            'signUrl' => $pending ? route('signatures.portal.show', ['tenant' => $slug, 'kind' => PolicySignableSource::KIND, 'reference' => $ack->id]) : null,
            'policy' => $fact === null || $document === null ? null : [
                'version' => $fact->version,
                'publishedOn' => Days::moment($fact->publishedAt),
                'sections' => PolicyText::sections($document->content, $this->workCenters->profile($center)->legalName ?? $person->companyName),
            ],
            'acknowledgment' => $ack === null ? null : [
                'documentId' => $ack->document_id,
                'state' => $ack->acknowledged_at === null ? 'pending' : 'confirmed',
                'on' => $ack->acknowledged_at === null ? null : Days::moment($ack->acknowledged_at),
                'actaUrl' => $ack->signature_id === null ? null : route('signatures.portal.print', [$slug, $ack->signature_id]),
            ],
        ];
    }
}

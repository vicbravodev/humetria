<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\PortalFrame;
use App\Modules\WorkerAccess\Data\PortalFrameData;
use App\Modules\WorkerAccess\Data\PortalLinks;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;

/** The portal's bar of the current company: Marcar is its Inicio where it keeps the registro de jornada. */
final readonly class CompanyPortalFrame implements PortalFrame
{
    public function __construct(private Companies $companies, private WorkerSections $sections) {}

    public function links(): PortalLinks
    {
        $company = $this->companies->current();
        $attendance = $company->allows('attendance');

        return new PortalLinks(
            route($attendance ? 'attendance.device.punch.show' : 'worker.home', $company->slug),
            $attendance ? route('attendance.device.week.show', $company->slug) : null,
            route('worker.pending', $company->slug),
            route('worker.account', $company->slug),
        );
    }

    public function for(WorkerIdentity $person): PortalFrameData
    {
        $sections = $this->sections->forWeb($person);

        return new PortalFrameData(
            $this->links(),
            // The web's own pages: whether the app has a screen for a tool (`external`) is the app's to read, not the page's.
            array_map(fn (WorkerSectionLink $link): array => ['key' => $link->key, 'label' => $link->label, 'description' => $link->description, 'href' => $link->href, 'pending' => $link->pending], $sections),
            array_sum(array_map(fn (WorkerSectionLink $section): int => $section->pending ?? 0, $sections)),
        );
    }
}

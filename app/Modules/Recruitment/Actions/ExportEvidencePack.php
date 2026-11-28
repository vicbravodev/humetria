<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Support\EvidencePack;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «Descargar evidencia NMX-R-025» (design §6.10, R26): the evidence pack of a period as a download, named by its days.
 * Every copy goes to the bitácora with its period and how many ads it carried; it holds nothing of any candidate.
 */
final readonly class ExportEvidencePack
{
    public function __construct(private EnsureRecruitmentDefaults $defaults, private EvidencePack $pack, private RecordAudit $audit) {}

    public function handle(CarbonImmutable $from, CarbonImmutable $to): StreamedResponse
    {
        $this->defaults->handle();
        ['bytes' => $bytes, 'vacancies' => $vacancies] = $this->pack->build($from, $to);
        $period = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
        $this->audit->handle('recruitment.evidence_exported', null, [...$period, 'vacancies' => $vacancies]);
        Log::info('recruitment.evidence_exported', [...$period, 'vacancies' => $vacancies]);

        return new StreamedResponse(function () use ($bytes): void {
            echo $bytes;
        }, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => "attachment; filename=\"evidencia-nmx-r-025-{$period['from']}-a-{$period['to']}.zip\"",
            'Cache-Control' => 'no-store, private',
        ]);
    }
}

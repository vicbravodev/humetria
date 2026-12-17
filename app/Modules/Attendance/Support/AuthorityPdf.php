<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\AuthorityRow;
use App\Modules\Tenancy\Data\WorkCenterProfile;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

/**
 * The report for the authority as a PDF the server lays out (Disposiciones de la STPS, Séptima V): letter landscape, who
 * the employer is (razón social, RFC and registro patronal), the center, and each person with their CURP and post, then
 * their days, as the printable sheet reads them (PrintableReport). A center's report is one part; a person's own record
 * («Mi registro») has one for each center they worked in, each with its own employer registration. It carries a folio, «Página n de m» on every page and
 * the digest of its data: the sha256 of the same report downloaded as JSON, so an inspector can check one against the
 * other. Never a position nor a device. Nothing remote is fetched and no PHP in it runs.
 */
final class AuthorityPdf
{
    /**
     * @param  list<array{employer: WorkCenterProfile, rows: list<AuthorityRow>}>  $sections  one per center, each with its rows
     *                                                                                        by person and date and each person's CURP
     * @param  array{folio: string, generatedAt: string, generatedBy: string|null, timezone: string, digest: string, empty: string}  $document
     * @return array{bytes: string, pages: int}
     */
    public static function render(array $sections, CarbonImmutable $from, CarbonImmutable $to, array $document): array
    {
        $html = view('attendance.report-pdf', [
            'title' => $sections === [] ? '' : $sections[0]['employer']->name,
            'sections' => array_map(fn (array $section): array => [
                'employer' => $section['employer'],
                'registration' => self::registration($section['employer']->employerRegistration),
                'report' => PrintableReport::of($section['rows']),
            ], $sections),
            'period' => PrintableReport::period($from, $to),
            ...$document,
        ])->render();

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->setPaper('letter', 'landscape');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans') ?? throw new RuntimeException('dompdf has no DejaVu Sans.');
        // On every page, once the count is known.
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 31, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 7, [0.34, 0.39, 0.37]);

        return ['bytes' => (string) $pdf->output(), 'pages' => $canvas->get_page_count()];
    }

    /** «Y54-12345-10-1», as the IMSS writes it; «Sin registro patronal» while neither the center nor the company has one. */
    public static function registration(?string $registration): string
    {
        return $registration === null
            ? 'Sin registro patronal'
            : substr($registration, 0, 3).'-'.substr($registration, 3, 5).'-'.substr($registration, 8, 2).'-'.substr($registration, 10);
    }
}

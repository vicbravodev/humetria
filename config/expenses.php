<?php

declare(strict_types=1);

/*
| The operational knobs of Gastos. What each company decides (levels, thresholds, deadlines, caps) lives in its own
| settings, not here.
*/
return [
    // The largest CFDI XML read, in KB: a real invoice is a few KB; anything bigger is refused before parsing.
    'max_xml_kb' => 1024,

    // The heaviest receipt kept, in KB: a PDF as it came, a photo once re-encoded (as the evidence of the other modules).
    'max_document_kb' => 20480,
    'max_photo_kb' => 8192,

    // The SAT is asked, in the background, whether each CFDI is still valid. Off by default (local, tests, staging):
    // nothing leaves and invoices stay «no consultado» (no SAT status); production turns it on with EXPENSES_SAT_ENABLED=true.
    'sat_enabled' => (bool) env('EXPENSES_SAT_ENABLED', false),
    'sat_url' => env('EXPENSES_SAT_URL', 'https://consultaqr.facturaelectronica.sat.gob.mx/ConsultaCFDIService.svc'),
    'sat_timeout_seconds' => (int) env('EXPENSES_SAT_TIMEOUT_SECONDS', 10),
];

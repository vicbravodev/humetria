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
];

<?php

declare(strict_types=1);

/*
| The operational knobs of Gastos. What each company decides (levels, thresholds, deadlines, caps) lives in its own
| settings, not here.
*/
return [
    // The largest CFDI XML read, in KB: a real invoice is a few KB; anything bigger is refused before parsing.
    'max_xml_kb' => 1024,
];

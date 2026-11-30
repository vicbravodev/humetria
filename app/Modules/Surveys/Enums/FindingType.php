<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Enums;

/** The kinds of «Lo que dicen los datos»; the panel writes each one's text from fixed es-MX templates, never free text. */
enum FindingType: string
{
    /** «Fortaleza»: the best rated. */
    case Strength = 'strength';

    /** «Oportunidad»: the worst rated. */
    case Opportunity = 'opportunity';

    /** «Cambio»: what moved most against the comparable application before (in a sum, from its first application to its last). */
    case Change = 'change';

    /** «Brecha»: the widest gap between two groups of a cut (in a sum, between two values of its field). */
    case Gap = 'gap';

    /** «Lo que distingue»: what separates most those who recommend from those who do not. */
    case Distinguishes = 'distinguishes';
}

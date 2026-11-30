<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Support\Readers;

use App\Modules\Assistant\Contracts\ComplianceReader;
use App\Modules\Assistant\Data\AssistantScope;
use App\Modules\Assistant\Data\ComplianceStatus;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Data\CompanySummary;

/**
 * «Marca», to the owner (who changes it): what of the company's own face is in place: a logo (and its dark version), an
 * accent, the icon of its people's app and an address for replies; and where its people sign in with it (M4), to share. States
 * and the company's own address only, never a file nor an email address.
 */
final readonly class BrandReader implements ComplianceReader
{
    public function __construct(private Companies $companies, private PanelLinks $links) {}

    public function status(AssistantScope $scope): ComplianceStatus
    {
        $company = $this->companies->current();

        return new ComplianceStatus('brand', 'Marca', 'not_applicable', 'Informativo', implode(' ', [
            self::look($company),
            $company->appIcon === null
                ? 'La app de tu gente usa el ícono de Humetría: súbelo antes de que la instalen (en iPhone el ícono no cambia después).'
                : 'La app de tu gente lleva tu ícono.',
            match (true) {
                $company->replyTo !== null => 'Las respuestas a tus correos llegan a la dirección que confirmaste.',
                $company->replyToPending => 'La dirección para respuestas espera que alguien abra su enlace: mientras, llegan a Humetría.',
                default => 'Las respuestas a tus correos llegan a Humetría.',
            },
            'La entrada al panel con tu marca, para compartirla con tu equipo, es '.route('company.login', $company->slug).'.',
        ]), $this->links->brand());
    }

    private static function look(CompanySummary $company): string
    {
        $color = $company->brandColor !== null;

        return match (true) {
            $company->logo === null && ! $color => 'Sin logo ni color propio: tus páginas y correos muestran tu nombre y el verde de Humetría.',
            $company->logo === null => 'Sin logo: tus páginas y correos muestran tu nombre, con tu color propio.',
            default => 'Tienes logo'.($company->darkLogo === null ? '' : ' (también para modo oscuro)').($color ? ' y color propio.' : '; sin color propio, el verde de Humetría.'),
        };
    }
}

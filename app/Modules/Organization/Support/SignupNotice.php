<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

/**
 * The privacy notice a person accepts on the signup form, with their company as the one responsible for their data. Each
 * request keeps the version it accepted; a change of the words is a new version.
 *
 * TODO-LEGAL: the words wait for legal review.
 */
final class SignupNotice
{
    public const int VERSION = 1;

    public static function text(string $company): string
    {
        return implode("\n\n", [
            "{$company} es responsable de los datos que escriba en este formulario: su nombre, sexo, celular, correo y puesto.",
            'Los usa solo para revisar su solicitud y, si la aprueba, darle de alta como persona trabajadora y enviarle su invitación a la aplicación. No los comparte con nadie más para otros fines.',
            'Si Recursos Humanos rechaza su solicitud, sus datos se borran a los 30 días. Para corregirlos o pedir que se borren antes, pregunte a Recursos Humanos de '.$company.'.',
        ]);
    }
}

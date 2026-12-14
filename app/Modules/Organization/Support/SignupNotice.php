<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

/**
 * The privacy notice a person accepts on the signup form, with their company as the one responsible for their data. Each
 * request keeps the version it accepted; a change of the words is a new version.
 *
 * TODO-LEGAL: the words are drafted from the LFPDPPP (DOF 20-03-2025) and wait for review by a lawyer.
 */
final class SignupNotice
{
    public const int VERSION = 2;

    public static function text(string $company, string $legalName, string $address): string
    {
        $who = $legalName === $company ? $company : "{$company} ({$legalName})";
        $days = config()->integer('organization.signup.retention_days');

        return implode("\n\n", [
            "{$who}, con domicilio en {$address}, es responsable de los datos que escriba en este formulario: su nombre, sexo, celular, correo y puesto. No le pedimos datos sensibles.",
            "Los usa solo para revisar su solicitud y, si la aprueba, darle de alta como persona trabajadora y enviarle su invitación a la aplicación. Para eso los maneja la plataforma que {$company} contrata y los proveedores de mensajería y correo que entregan su invitación; ninguno los usa para otros fines.",
            "Sus datos se borran a los {$days} días de que Recursos Humanos decide su solicitud, sea que la apruebe o la rechace; si la aprueba, usted queda como persona trabajadora de {$company}. Mientras la solicitud espera decisión, se conserva.",
            "Puede acceder a sus datos, corregirlos, pedir que se cancelen u oponerse a su uso (derechos ARCO), y retirar su consentimiento, por escrito a Recursos Humanos de {$company}, en {$address}. Le responderán en un máximo de 20 días hábiles.",
            'Si considera que sus derechos no fueron atendidos, puede presentar su queja ante la Secretaría Anticorrupción y Buen Gobierno.',
        ]);
    }
}

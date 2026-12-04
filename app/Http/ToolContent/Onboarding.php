<?php

declare(strict_types=1);

namespace App\Http\ToolContent;

use App\Http\ToolPages;

/**
 * The public page of Ingreso de personal (/ingreso-de-personal). What it says of the law comes from
 * docs/normas/reclutamiento (C-13 to C-18); its screenshots are the demo company's, in public/images/tools.
 *
 * @phpstan-import-type Page from ToolPages
 */
final class Onboarding
{
    /** @return Page */
    public static function page(): array
    {
        return [
            'title' => 'Expediente de ingreso y contrato del artículo 25 de la LFT',
            'description' => 'Cada persona nueva sube sus documentos desde el celular, RH los revisa uno por uno y el contrato del artículo 25 sale listo para firmar.',
            'name' => 'Ingreso de personal',
            'family' => 'Talento',
            'chip' => 'Contrato por escrito · LFT, art. 25',
            'h1' => 'Los documentos y el contrato de cada persona nueva, antes de su primer día',
            'lead' => 'Cada persona nueva sube sus documentos desde su portal, RH acepta o rechaza cada uno con su motivo y el contrato del artículo 25 se arma con la oferta aceptada, listo para imprimir y firmar.',
            'proof' => 'El contrato no se imprime mientras le falte una fracción. El acuse con la llave registra que la persona lo leyó; no sustituye la firma en papel.',
            'norm' => [
                'title' => 'Qué pide la ley',
                'lead' => 'El contrato individual va por escrito, con lo que fija el artículo 25, y nunca se pide un certificado de no embarazo.',
                'facts' => [
                    [
                        'label' => 'Contrato escrito',
                        'value' => '10 fracciones',
                        'note' => 'LFT, art. 25',
                    ],
                    [
                        'label' => 'Certificado de no embarazo',
                        'value' => 'Nunca',
                        'note' => 'LFT, art. 133 fr. XIV',
                    ],
                    [
                        'label' => 'Periodo de prueba',
                        'value' => 'Hasta 30 días',
                        'note' => 'O 180 para dirección o especialistas · LFT, art. 39-A',
                    ],
                ],
                'rules' => [
                    [
                        'text' => 'El contrato escrito lleva los datos de las partes, el tipo de relación y su periodo de prueba, los servicios, el lugar, la jornada, el salario, el día y lugar de pago, la capacitación, los descansos y vacaciones, y los beneficiarios.',
                        'source' => 'LFT, art. 25',
                    ],
                    [
                        'text' => 'Ningún patrón puede exigir un certificado de no embarazo para contratar, conservar o ascender a una persona.',
                        'source' => 'LFT, art. 133 fr. XIV',
                    ],
                    [
                        'text' => 'El periodo de prueba va por escrito y no se repite.',
                        'source' => 'LFT, arts. 39-C y 39-D',
                    ],
                ],
                'note' => 'El acuse con la llave es evidencia de entrega. Lo que vale ante la autoridad laboral es el contrato firmado en papel.',
            ],
            'guideLink' => false,
            'pick' => null,
            'steps' => [
                [
                    'title' => 'Se abre el expediente',
                    'text' => 'Al contratar o dar de alta a alguien, con los documentos de tu catálogo.',
                    'shot' => 'onboarding-01-files',
                    'alt' => 'Los ingresos con su avance',
                ],
                [
                    'title' => 'La persona sube lo suyo',
                    'text' => 'Desde su celular, con recordatorios por correo y WhatsApp.',
                    'shot' => 'onboarding-10-portal-mobile',
                    'alt' => 'Mi ingreso en el celular de la persona, con los documentos que le faltan',
                ],
                [
                    'title' => 'RH revisa y arma el contrato',
                    'text' => 'Acepta o rechaza cada documento y completa lo que la oferta no dice.',
                    'shot' => 'onboarding-02-file',
                    'alt' => 'El expediente de ingreso de una persona',
                ],
            ],
            'features' => [
                [
                    'kicker' => 'Documentos',
                    'title' => 'Cada documento revisado, con su motivo si se rechaza',
                    'text' => 'INE, CURP, constancia de situación fiscal, NSS, comprobante de domicilio, acta de nacimiento y cuenta para nómina, o el catálogo que fije tu empresa.',
                    'bullets' => [
                        'El catálogo no acepta pruebas de embarazo, VIH ni salud reproductiva',
                        'Abrir un documento queda en la bitácora',
                        'Recordatorio cada 3 días hábiles, máximo 2',
                    ],
                    'shot' => 'onboarding-03-documents',
                    'alt' => 'Documentos aceptados, rechazados y por revisar',
                    'caption' => 'Documentos aceptados, rechazados y por revisar',
                ],
                [
                    'kicker' => 'Contrato',
                    'title' => 'El contrato del artículo 25, sin fracciones vacías',
                    'text' => 'Parte de la oferta aceptada y de lo que capturó la persona; RH escribe lo que la oferta no dice, como el día y el lugar de pago.',
                    'bullets' => [
                        'Dice qué fracción falta y qué le falta',
                        'Respeta el límite del periodo de prueba',
                        'Se imprime en el membrete de tu empresa',
                    ],
                    'shot' => 'onboarding-04-contract',
                    'alt' => 'El contrato con la fracción que falta',
                    'caption' => 'El contrato con la fracción que falta',
                ],
                [
                    'kicker' => 'Acuse',
                    'title' => 'La persona lo lee y firma el acuse con su llave',
                    'text' => 'En «Mi ingreso» lee su contrato y firma con su llave de acceso que lo recibió y lo leyó.',
                    'bullets' => [
                        'Guarda la fecha y la versión exacta del texto que leyó',
                        'Si RH cambia los términos, pide un acuse nuevo',
                        'No sustituye la firma en papel',
                    ],
                    'shot' => 'onboarding-10-portal-mobile',
                    'alt' => 'Mi ingreso en el celular de la persona',
                    'caption' => 'Mi ingreso, en su celular: ahí lee su contrato cuando RH lo termina',
                ],
            ],
            'beforeAfterTitle' => 'Del sobre con copias al expediente que avisa qué falta',
            'beforeAfter' => [
                [
                    'before' => 'Copias en papel que se pierden',
                    'after' => 'Documentos en el expediente, revisados uno por uno',
                ],
                [
                    'before' => 'Llamadas para pedir lo que falta',
                    'after' => 'Recordatorios por correo y WhatsApp',
                ],
                [
                    'before' => 'Contratos de plantilla con huecos',
                    'after' => 'Un contrato que no se imprime con una fracción vacía',
                ],
                [
                    'before' => 'Sin constancia de que la persona lo leyó',
                    'after' => 'Acuse con su llave',
                ],
            ],
            'audience' => [
                [
                    'who' => 'RH',
                    'title' => 'Ve qué falta en cada ingreso',
                    'text' => 'El avance de cada persona y los documentos por revisar.',
                ],
                [
                    'who' => 'La persona nueva',
                    'title' => 'Sabe qué entregar',
                    'text' => 'Y lo sube desde su celular antes de su primer día.',
                ],
                [
                    'who' => 'Dueños',
                    'title' => 'Contratos completos',
                    'text' => 'Cada contrato con sus diez fracciones.',
                ],
            ],
            'privacy' => [
                'title' => 'Sus documentos los abre solo quien tiene permiso',
                'items' => [
                    [
                        'title' => 'Permiso propio',
                        'text' => 'Abrir, aceptar o rechazar un documento pide su propio permiso.',
                    ],
                    [
                        'title' => 'Cada apertura queda',
                        'text' => 'Ver un documento queda en la bitácora.',
                    ],
                    [
                        'title' => 'Datos solo ya contratada',
                        'text' => 'Estado civil, domicilio y beneficiarios se piden después de contratar, cifrados.',
                    ],
                    [
                        'title' => 'Lo que no se pide',
                        'text' => 'Ninguna prueba de embarazo, VIH ni salud reproductiva.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'question' => '¿Qué lleva un contrato individual de trabajo?',
                    'answer' => 'Los datos de las partes, el tipo de relación y su periodo de prueba, los servicios, el lugar, la jornada, el salario, el día y lugar de pago, la capacitación, los descansos y vacaciones, y los beneficiarios (LFT, art. 25).',
                ],
                [
                    'question' => '¿El acuse en el portal sustituye la firma?',
                    'answer' => 'No. Es evidencia de que la persona recibió y leyó el contrato; el contrato se firma en papel.',
                ],
                [
                    'question' => '¿Puedo pedir un certificado de no embarazo?',
                    'answer' => 'No. La LFT lo prohíbe (art. 133 fr. XIV), y el catálogo de documentos no lo acepta.',
                ],
                [
                    'question' => '¿Se abre un expediente para quien ya trabajaba en la empresa?',
                    'answer' => 'Al importar tu plantilla, solo a quien tiene fecha de ingreso en los últimos 30 días o posterior. RH abre a mano el de quien lo necesite; una reactivación siempre abre uno.',
                ],
            ],
            'related' => [
                [
                    'key' => 'recruitment',
                    'why' => 'El contrato parte de la oferta aceptada.',
                ],
                [
                    'key' => 'org_chart',
                    'why' => 'La persona entra con su jefe y su área.',
                ],
                [
                    'key' => 'leave',
                    'why' => 'Su antigüedad corre desde su ingreso, o desde la que le reconozcas.',
                ],
            ],
            'film' => [
                'name' => 'humetria-onboarding',
                'title' => 'Ingreso de personal en Humetría',
                'description' => 'Cuando alguien entra se abre su expediente con los documentos que pide la empresa; la persona sube cada uno desde su portal, Recursos Humanos lo acepta o lo regresa con su motivo, y el contrato del artículo 25 se arma con la oferta aceptada, listo para imprimir y firmar en papel.',
                'duration' => 24,
                'uploaded' => '2026-12-03',
            ],
        ];
    }
}

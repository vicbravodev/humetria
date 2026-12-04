<?php

declare(strict_types=1);

namespace App\Http\ToolContent;

use App\Http\ToolPages;

/**
 * The public page of Reclutamiento (/reclutamiento-y-seleccion). What it says of the law comes from
 * docs/normas/reclutamiento and docs/normas/nmx-r-025; its screenshots are the demo company's, in public/images/tools.
 *
 * @phpstan-import-type Page from ToolPages
 */
final class Recruitment
{
    /** @return Page */
    public static function page(): array
    {
        return [
            'title' => 'Software de reclutamiento: vacantes, candidatos, entrevistas',
            'description' => 'Publica tus vacantes en tu página de empleos, entrevista con el mismo kit para todos y lleva a cada candidato de la postulación a la contratación.',
            'name' => 'Reclutamiento',
            'family' => 'Talento',
            'chip' => 'Contratar sin discriminar · LFT, arts. 3 y 133',
            'h1' => 'De la plaza que pide el jefe a la persona contratada',
            'lead' => 'El jefe pide la plaza, RH publica la vacante en la página de empleos de tu empresa y cada candidato avanza por su proceso: entrevistas con su kit y su calificación, oferta y contratación. Al contratar, la persona entra a tu plantilla sin capturarla otra vez.',
            'proof' => 'La IA sugiere y lee el CV; cada etapa la mueve una persona. Los datos de quien no se contrató se bloquean y se borran al vencer su plazo.',
            'norm' => [
                'title' => 'Qué pide la ley al reclutar',
                'lead' => 'La Ley Federal del Trabajo prohíbe excluir por edad, sexo o estado civil, y la ley de datos personales fija qué se hace con los datos de cada candidato.',
                'facts' => [
                    [
                        'label' => 'Certificado de no embarazo',
                        'value' => 'Nunca',
                        'note' => 'LFT, art. 133 fr. XIV',
                    ],
                    [
                        'label' => 'Postularse',
                        'value' => 'Sin costo',
                        'note' => 'LFT, art. 133 fr. III',
                    ],
                    [
                        'label' => 'Derechos ARCO',
                        'value' => 'Respuesta en 20 días',
                        'note' => 'LFPDPPP, art. 31',
                    ],
                ],
                'rules' => [
                    [
                        'text' => 'Nadie se queda fuera por origen, género, edad, discapacidad, salud, religión o estado civil; pedir lo que el puesto exige no es discriminar.',
                        'source' => 'LFT, arts. 3 y 133 fr. I',
                    ],
                    [
                        'text' => 'El aviso de privacidad se pone a disposición al recabar los datos, y el consentimiento se puede revocar.',
                        'source' => 'LFPDPPP, arts. 7, 15 y 16',
                    ],
                    [
                        'text' => 'Cuando dejan de ser necesarios, los datos se bloquean y después se suprimen, al terminar su plazo de conservación.',
                        'source' => 'LFPDPPP, art. 10',
                    ],
                    [
                        'text' => 'La persona puede oponerse a un tratamiento automatizado que, sin intervención humana, evalúe su rendimiento profesional.',
                        'source' => 'LFPDPPP, art. 26 fr. II',
                    ],
                ],
                'note' => 'Humetría apoya el requisito de reclutamiento de la NMX-R-025 y arma su evidencia para tu revisión; no audita ni certifica la norma.',
            ],
            'guideLink' => false,
            'pick' => [
                'title' => '¿Qué pasa con los datos de quien no contratas?',
                'lead' => 'Cada candidato tiene fecha de salida. Tu empresa fija el plazo de conservación y el de la bolsa de talento; estos son los que trae por omisión. El bloqueo dura 30 días fijos.',
                'question' => 'Momento',
                'options' => [
                    [
                        'label' => 'Termina su proceso',
                        'answer' => '6 meses',
                        'detail' => 'Corre el plazo de tu empresa antes de bloquear sus datos.',
                    ],
                    [
                        'label' => 'Vence el plazo',
                        'answer' => 'Bloqueado',
                        'detail' => 'Sale de listas y búsquedas durante 30 días.',
                    ],
                    [
                        'label' => 'Termina el bloqueo',
                        'answer' => 'Borrado',
                        'detail' => 'Con sus postulaciones, evaluaciones, consentimientos y archivos.',
                    ],
                    [
                        'label' => 'Bolsa de talento',
                        'answer' => '2 años',
                        'detail' => 'Con su propia casilla; 30 días antes se le pide renovar.',
                    ],
                ],
            ],
            'steps' => [
                [
                    'title' => 'El jefe pide la plaza',
                    'text' => 'Desde su portal manda la requisición y RH la aprueba.',
                    'shot' => 'recruitment-10-requisition-mobile',
                    'alt' => 'La plaza que pidió el jefe desde su portal, esperando a RH',
                ],
                [
                    'title' => 'RH publica la vacante',
                    'text' => 'Con su rango salarial y la declaración de no discriminación, en la página de empleos de tu empresa.',
                    'shot' => 'recruitment-02-careers',
                    'alt' => 'La página de empleos de la empresa con sus vacantes',
                ],
                [
                    'title' => 'Entrevista, oferta y contratación',
                    'text' => 'Cada entrevistador califica con el mismo kit y el candidato acepta la oferta desde su seguimiento.',
                    'shot' => 'recruitment-03-pipeline',
                    'alt' => 'Los candidatos de una vacante, cada uno en su etapa',
                ],
            ],
            'features' => [
                [
                    'kicker' => 'Página de empleos',
                    'title' => 'Tus vacantes, con tu marca, y una postulación sin cuenta',
                    'text' => 'Cada vacante tiene su página, con su rango salarial y la declaración de no discriminación. El candidato se postula sin crear una cuenta y sigue su proceso con su enlace.',
                    'bullets' => [
                        'Nombre, correo y CV; sin campos de edad, sexo, foto ni salud',
                        'El aviso de privacidad de tu empresa, con su versión',
                        'Las vacantes internas salen en el portal de tu gente',
                    ],
                    'shot' => 'recruitment-04-vacancy-page',
                    'alt' => 'La página pública de una vacante',
                    'caption' => 'La página pública de una vacante',
                ],
                [
                    'kicker' => 'Entrevista estructurada',
                    'title' => 'Mismas preguntas, mismo orden, cada quien su calificación',
                    'text' => 'Cada etapa de entrevista lleva su kit: preguntas ligadas al perfil y una escala de 1 a 4 con anclas. Nadie ve la calificación de otro antes de dar la suya.',
                    'bullets' => [
                        'Invitación con su archivo de calendario',
                        'Recordatorio al candidato la víspera',
                        'El jefe que contrata califica desde su portal',
                    ],
                    'shot' => 'recruitment-05-scorecard',
                    'alt' => 'La calificación de una entrevista con su kit',
                    'caption' => 'La calificación de una entrevista con su kit',
                ],
                [
                    'kicker' => 'IA de apoyo',
                    'title' => 'La IA propone; la decisión es de quien entrevista',
                    'text' => 'Marca las frases de un anuncio que piden edad, sexo o apariencia, propone preguntas y lee el CV requisito por requisito, con la cita que lo respalda.',
                    'bullets' => [
                        'Nunca mueve una etapa ni descarta a nadie',
                        'El CV llega al modelo sin nombre, correo, teléfono, CURP ni edad',
                        'Quien se opone no se evalúa con IA',
                    ],
                    'shot' => 'recruitment-03-pipeline',
                    'alt' => 'Los candidatos de una vacante por etapa, que avanzan solo cuando alguien los mueve',
                    'caption' => 'Una postulación avanza solo cuando una persona la mueve',
                ],
                [
                    'kicker' => 'Evidencia de igualdad',
                    'title' => 'El paquete de evidencia de la NMX-R-025, en una descarga',
                    'text' => 'Descarga los anuncios del periodo, la declaración, el catálogo de puestos, los kits de entrevista y tu procedimiento, sin ningún dato de candidatos.',
                    'bullets' => [
                        'Hasta 12 meses por paquete',
                        'Cada descarga queda en la bitácora',
                        'Apoyo para tu revisión, no una certificación',
                    ],
                    'shot' => 'recruitment-07-metrics',
                    'alt' => 'Métricas y descarga de la evidencia',
                    'caption' => 'Métricas y descarga de la evidencia',
                ],
            ],
            'beforeAfterTitle' => 'Del CV en el correo a un proceso con historial',
            'beforeAfter' => [
                [
                    'before' => 'CVs regados entre correos y WhatsApp',
                    'after' => 'Cada candidato en su etapa, con su historial',
                ],
                [
                    'before' => 'Anuncios que piden edad o sexo',
                    'after' => 'Revisión del anuncio y declaración de no discriminación',
                ],
                [
                    'before' => 'Entrevistas que dependen de quién pregunta',
                    'after' => 'Kit de entrevista y calificación individual',
                ],
                [
                    'before' => 'Datos de candidatos guardados sin plazo',
                    'after' => 'Bloqueo y borrado al vencer su plazo',
                ],
            ],
            'audience' => [
                [
                    'who' => 'RH',
                    'title' => 'Un tablero por vacante',
                    'text' => 'Requisiciones, candidatos por etapa, ofertas y métricas.',
                ],
                [
                    'who' => 'Jefes que contratan',
                    'title' => 'Piden la plaza y califican',
                    'text' => 'Desde su portal, sin cuenta del panel; nunca mueven etapas.',
                ],
                [
                    'who' => 'Candidatos',
                    'title' => 'Saben en qué va su proceso',
                    'text' => 'Con su enlace: su etapa, su entrevista, su oferta y sus datos.',
                ],
            ],
            'privacy' => [
                'title' => 'Lo que se pide al candidato, y hasta cuándo se guarda',
                'items' => [
                    [
                        'title' => 'Lo que no se pide',
                        'text' => 'Ni edad, ni sexo, ni estado civil, ni foto, ni salud.',
                    ],
                    [
                        'title' => 'Plazo y borrado',
                        'text' => '6 meses por omisión, 30 días bloqueado y después se borra.',
                    ],
                    [
                        'title' => 'Sus derechos desde su enlace',
                        'text' => 'Pide una copia, una corrección o el borrado; RH ve el plazo de 20 días.',
                    ],
                    [
                        'title' => 'Cada empresa, sus candidatos',
                        'text' => 'Ninguna empresa sabe si alguien se postuló en otra.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'question' => '¿Puedo pedir edad o sexo en una vacante?',
                    'answer' => 'No como requisito para excluir: la LFT lo prohíbe (arts. 3 y 133 fr. I). Lo que el puesto exige, como una licencia o un oficio, sí se pide.',
                ],
                [
                    'question' => '¿La IA decide a quién contratar?',
                    'answer' => 'No. Propone y lee el CV contra el perfil, pero cada etapa la mueve una persona y queda en el historial.',
                ],
                [
                    'question' => '¿Cuánto tiempo guardo los datos de un candidato?',
                    'answer' => 'El plazo de conservación lo fija tu empresa en su aviso; por omisión, 6 meses después de su proceso. Siguen 30 días fijos de bloqueo y luego se borran. Bloquear antes de suprimir lo pide la LFPDPPP (art. 10).',
                ],
                [
                    'question' => '¿El candidato necesita crear una cuenta?',
                    'answer' => 'No. Se postula desde la página de la vacante y sigue su proceso con su enlace personal.',
                ],
                [
                    'question' => '¿Humetría certifica la NMX-R-025?',
                    'answer' => 'No. Arma la evidencia del requisito de reclutamiento para tu revisión; la decisión es del organismo que audita.',
                ],
            ],
            'related' => [
                [
                    'key' => 'onboarding',
                    'why' => 'Al contratar a alguien de fuera, su expediente de ingreso se abre solo.',
                ],
                [
                    'key' => 'org_chart',
                    'why' => 'La persona contratada entra a tu plantilla con su jefe.',
                ],
                [
                    'key' => 'compensation',
                    'why' => 'Con Compensación, el rango de la vacante sale de tu tabulador.',
                ],
            ],
            'film' => [
                'name' => 'humetria-recruitment',
                'title' => 'Reclutamiento en Humetría',
                'description' => 'El jefe pide la plaza desde su portal y Recursos Humanos publica la vacante en la página de empleos de la empresa; cada candidato avanza de etapa solo cuando alguien de RH lo mueve, cada entrevista se califica de 1 a 4 con su kit y, al contratar, la persona entra a la plantilla sin capturarla otra vez.',
                'duration' => 27,
                'uploaded' => '2026-12-03',
            ],
        ];
    }
}

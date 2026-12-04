<?php

declare(strict_types=1);

namespace App\Http\ToolContent;

use App\Http\ToolPages;

/**
 * The public page of Encuestas (/encuestas). What it says comes from the README of app/Modules/Surveys; its
 * screenshots are the demo company's, in public/images/tools.
 *
 * @phpstan-import-type Page from ToolPages
 */
final class Surveys
{
    /** @return Page */
    public static function page(): array
    {
        return [
            'title' => 'Encuestas internas con tus preguntas: enlace, QR o tableta',
            'description' => 'Encuestas internas con tus preguntas, anónimas o identificadas, por enlace, QR o tableta. Las anónimas muestran solo los grupos que llegan a tu mínimo.',
            'name' => 'Encuestas',
            'family' => 'Escucha a tu gente',
            'chip' => 'Anónima o identificada · se decide al crearla',
            'h1' => 'Tus propias preguntas, y cada quien sabe antes si su respuesta lleva nombre',
            'lead' => 'Arma la encuesta que necesites: una capacitación, el comedor, un evento, un cambio. Aplícala por enlace personal, enlace abierto, QR o tableta, y lee sus resultados: en una anónima, solo los grupos que llegan al mínimo de tu empresa.',
            'proof' => 'Cada encuesta es anónima o identificada, y quien contesta lo lee antes de empezar. Para medir el clima con preguntas probadas, está Clima y pulso.',
            'norm' => null,
            'guideLink' => false,
            'pick' => [
                'title' => '¿Anónima o identificada?',
                'lead' => 'Se elige al crearla y queda fija al lanzar la primera aplicación. Para usar el otro modo, se duplica.',
                'question' => 'Modo de la encuesta',
                'options' => [
                    [
                        'label' => 'Anónima',
                        'answer' => 'La respuesta no se liga a la persona',
                        'detail' => 'La respuesta no guarda persona, invitación ni hora; los resultados salen por grupo, con el mínimo de tu empresa, al cerrar.',
                    ],
                    [
                        'label' => 'Identificada',
                        'answer' => 'RH ve quién contestó qué',
                        'detail' => 'La persona lo lee antes de empezar; ver por persona y exportar quedan en la bitácora.',
                    ],
                ],
            ],
            'steps' => [
                [
                    'title' => 'Armas la encuesta',
                    'text' => 'Escalas, matrices, opciones, texto y recomendación, con saltos.',
                    'shot' => 'surveys-01-builder',
                    'alt' => 'El constructor de la encuesta',
                ],
                [
                    'title' => 'La aplicas',
                    'text' => 'Por enlace personal, enlace abierto con su QR o en una tableta.',
                    'shot' => 'surveys-10-respond-mobile',
                    'alt' => 'Una encuesta abierta en el celular de quien contesta',
                ],
                [
                    'title' => 'Lees los resultados',
                    'text' => 'El indicador principal, qué mover primero y los hallazgos.',
                    'shot' => 'surveys-02-results',
                    'alt' => 'Los resultados de una encuesta cerrada',
                ],
            ],
            'features' => [
                [
                    'kicker' => 'Constructor',
                    'title' => 'Escalas, matrices, opciones y texto, con saltos',
                    'text' => 'Una pregunta principal con su meta guía la lectura. Número y fecha solo existen en las identificadas: en una anónima podrían señalar a alguien.',
                    'bullets' => [
                        'Pregunta principal con su meta',
                        'Saltos por respuesta',
                        'Duplica una encuesta para usar el otro modo',
                    ],
                    'shot' => 'surveys-03-builder-question',
                    'alt' => 'Una pregunta en el constructor',
                    'caption' => 'Una pregunta en el constructor',
                ],
                [
                    'kicker' => 'Canales',
                    'title' => 'Enlace personal, abierto, QR o tableta',
                    'text' => 'Cada persona de tu plantilla recibe su enlace por correo o WhatsApp, o la encuesta se abre a todos con un QR o en una tableta del centro.',
                    'bullets' => [
                        'El enlace personal toma una sola respuesta',
                        'Un canal por persona, con recordatorio',
                        'La tableta no deja en el aparato nada de quien contestó',
                    ],
                    'shot' => 'surveys-04-channels',
                    'alt' => 'Los canales de una aplicación',
                    'caption' => 'Los canales de una aplicación',
                ],
                [
                    'kicker' => 'Resultados',
                    'title' => 'Qué mover primero, según tu pregunta principal',
                    'text' => 'El indicador principal contra su meta y la aplicación anterior, la matriz de prioridades y los hallazgos; en una anónima, todo con el mínimo por grupo.',
                    'bullets' => [
                        'Matriz de prioridades desde 30 respuestas',
                        'Textos solo con 10 o más',
                        'En una anónima, nada hasta cerrar',
                    ],
                    'shot' => 'surveys-05-priorities',
                    'alt' => 'La matriz de prioridades',
                    'caption' => 'La matriz de prioridades',
                ],
            ],
            'beforeAfterTitle' => 'Del formulario suelto a la encuesta que dice quién verá cada respuesta',
            'beforeAfter' => [
                [
                    'before' => 'Formularios sueltos sin regla de privacidad',
                    'after' => 'Anónima o identificada, dicho antes de empezar',
                ],
                [
                    'before' => 'Respuestas en una hoja que cualquiera abre',
                    'after' => 'En las anónimas, solo grupos con tu mínimo',
                ],
                [
                    'before' => 'Encuestas en papel en planta',
                    'after' => 'QR o tableta en el centro',
                ],
                [
                    'before' => 'Resultados sin comparación',
                    'after' => 'Contra su meta y la aplicación anterior',
                ],
            ],
            'audience' => [
                [
                    'who' => 'RH',
                    'title' => 'Pregunta lo que necesita',
                    'text' => 'Sin esperar a la siguiente encuesta de clima.',
                ],
                [
                    'who' => 'Dueños',
                    'title' => 'Ven todas las encuestas',
                    'text' => 'El resto de RH, las suyas y las que le comparten.',
                ],
                [
                    'who' => 'La persona trabajadora',
                    'title' => 'Sabe quién verá su respuesta',
                    'text' => 'Lo lee antes de la primera pregunta.',
                ],
            ],
            'privacy' => [
                'title' => 'Anónima sin llaves, o identificada y avisada',
                'items' => [
                    [
                        'title' => 'Sin llave ni hora',
                        'text' => 'En una anónima, la respuesta no guarda persona, invitación ni hora.',
                    ],
                    [
                        'title' => 'Mínimo por grupo',
                        'text' => 'El de tu empresa, 5 por omisión, fijo al lanzar.',
                    ],
                    [
                        'title' => 'Resultados al cerrar',
                        'text' => 'Mientras una anónima está abierta, no hay resultados.',
                    ],
                    [
                        'title' => 'Identificada con bitácora',
                        'text' => 'Ver por persona y exportar quedan registrados.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'question' => '¿En qué se distingue de Clima y pulso?',
                    'answer' => 'Clima y pulso trae preguntas probadas para medir el compromiso y compararlo en el tiempo. Encuestas es para tus propias preguntas.',
                ],
                [
                    'question' => '¿La encuesta es anónima?',
                    'answer' => 'Si la creaste anónima, sí: la respuesta no guarda quién la contestó y los resultados salen por grupo, con el mínimo de tu empresa. Si la creaste identificada, la persona lo lee antes de empezar.',
                ],
                [
                    'question' => '¿Alguien puede contestar dos veces?',
                    'answer' => 'Con el enlace personal, no. Por enlace abierto o tableta nada lo impide; la aplicación cierra en su fecha.',
                ],
                [
                    'question' => '¿Qué pasa si un grupo es muy pequeño?',
                    'answer' => 'Debajo del mínimo de tu empresa no se muestra. Con mínimo 1, la pantalla advierte que un grupo muy pequeño podría identificar respuestas.',
                ],
            ],
            'related' => [
                [
                    'key' => 'engagement',
                    'why' => 'Para medir el clima con preguntas probadas.',
                ],
                [
                    'key' => 'complaints',
                    'why' => 'Para lo que alguien necesita contar en privado.',
                ],
                [
                    'key' => 'org_chart',
                    'why' => 'Los resultados se cortan por centro, área y antigüedad.',
                ],
            ],
            'film' => [
                'name' => 'humetria-surveys',
                'title' => 'Encuestas en Humetría',
                'description' => 'RH arma una encuesta con sus propias preguntas y la aplica por enlace, código QR o tableta; quien contesta lee antes si su respuesta lleva nombre, y en una encuesta anónima RH ve solo los grupos que llegan al mínimo de su empresa.',
                'duration' => 26,
                'uploaded' => '2026-12-03',
            ],
        ];
    }
}

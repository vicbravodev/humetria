<?php

declare(strict_types=1);

namespace App\Http\ToolContent;

use App\Http\ToolPages;

/**
 * The public page of Gastos y viáticos (/gastos-y-viaticos). What it says of the law comes from docs/normas/gastos; its
 * screenshots are the demo company's, in public/images/tools.
 *
 * @phpstan-import-type Page from ToolPages
 */
final class Expenses
{
    /** @return Page */
    public static function page(): array
    {
        return [
            'title' => 'Control de gastos y viáticos con CFDI: anticipos, reembolsos',
            'description' => 'Anticipos y reembolsos que aprueba el jefe y revisa contabilidad, con la factura CFDI leída al subirla y consultada ante el SAT, desde el celular.',
            'name' => 'Gastos y viáticos',
            'family' => 'Personas y sueldos',
            'chip' => 'Viáticos con comprobante fiscal · LISR, art. 28 fr. V',
            'h1' => 'Anticipos y reembolsos sin perseguir recibos',
            'lead' => 'La persona pide desde su celular, su jefe aprueba según el organigrama y contabilidad libera, revisa cada comprobante y registra el pago. El XML de la factura se lee en cuanto se sube.',
            'proof' => 'Humetría no mueve dinero: registra lo que se decidió. Cada factura se usa una sola vez en tu empresa.',
            'norm' => [
                'title' => 'Qué pide la ley',
                'lead' => 'Para deducirse, un gasto va amparado con comprobante fiscal, y los viáticos que no se comprueban dejan de estar exentos para la persona.',
                'facts' => [
                    [
                        'label' => 'Viáticos en territorio nacional',
                        'value' => 'Con comprobante fiscal',
                        'note' => 'LISR, art. 28 fr. V',
                    ],
                    [
                        'label' => 'Exentos para la persona',
                        'value' => 'Si se comprueban',
                        'note' => 'LISR, art. 93 fr. XVII',
                    ],
                    [
                        'label' => 'Constancia anual de viáticos',
                        'value' => 'A más tardar el 15 de febrero',
                        'note' => 'LISR, art. 99 fr. VI',
                    ],
                ],
                'rules' => [
                    [
                        'text' => 'Para deducir, el gasto debe estar amparado con un comprobante fiscal.',
                        'source' => 'LISR, art. 27 fr. III',
                    ],
                    [
                        'text' => 'Los viáticos realizados en territorio nacional deben estar amparados con un comprobante fiscal.',
                        'source' => 'LISR, art. 28 fr. V',
                    ],
                    [
                        'text' => 'No se paga ISR por los viáticos efectivamente erogados en servicio del patrón que se comprueban con sus comprobantes fiscales.',
                        'source' => 'LISR, art. 93 fr. XVII',
                    ],
                    [
                        'text' => 'El patrón entrega a más tardar el 15 de febrero constancia del monto total de los viáticos pagados en el año.',
                        'source' => 'LISR, art. 99 fr. VI',
                    ],
                ],
                'note' => 'Humetría no calcula impuestos ni decide qué es deducible: eso lo resuelve tu empresa con su asesor.',
            ],
            'guideLink' => false,
            'pick' => [
                'title' => '¿Anticipo o reembolso?',
                'lead' => 'Dos momentos del dinero, y cada uno cierra de otra forma.',
                'question' => 'Cuándo se pide',
                'options' => [
                    [
                        'label' => 'Antes de gastar',
                        'answer' => 'Anticipo',
                        'detail' => 'Contabilidad entrega el dinero, la persona comprueba lo real en el plazo de tu empresa (10 días hábiles por omisión) y lo que sobra se devuelve.',
                    ],
                    [
                        'label' => 'Después de gastar',
                        'answer' => 'Reembolso',
                        'detail' => 'Se pide ya con sus comprobantes; aprobado, contabilidad lo marca pagado.',
                    ],
                ],
            ],
            'steps' => [
                [
                    'title' => 'La persona pide',
                    'text' => 'Desde su portal, con motivo, fechas y partidas.',
                    'shot' => 'expenses-10-portal-request-mobile',
                    'alt' => 'Nueva solicitud en el celular',
                ],
                [
                    'title' => 'Su jefe aprueba',
                    'text' => 'Según el organigrama; si no contesta, sube al siguiente.',
                    'shot' => 'expenses-04-requests',
                    'alt' => 'Las solicitudes de gasto, dos con su jefe y una con contabilidad',
                ],
                [
                    'title' => 'Contabilidad revisa y registra el pago',
                    'text' => 'Comprobante por comprobante, con lo que se leyó de cada factura.',
                    'shot' => 'expenses-02-review',
                    'alt' => 'La revisión de una comprobación por contabilidad',
                ],
            ],
            'features' => [
                [
                    'kicker' => 'Comprobación',
                    'title' => 'La factura se lee al subirla',
                    'text' => 'El XML se revisa al momento: CFDI de ingreso timbrado, en pesos, a nombre de tu empresa y sin usar antes en ella.',
                    'bullets' => [
                        'El estado ante el SAT informa, nunca bloquea',
                        'Sin factura: foto del recibo, marcada no deducible',
                        'Topes por categoría y nivel; pasarse marca, no bloquea',
                    ],
                    'shot' => 'expenses-03-receipt',
                    'alt' => 'Un comprobante con lo que se leyó de su factura',
                    'caption' => 'Un comprobante con lo que se leyó de su factura',
                ],
                [
                    'kicker' => 'Aprobación',
                    'title' => 'Cada solicitud sigue la línea de mando y no se queda parada',
                    'text' => 'La solicitud sigue la línea de mando del organigrama, con los niveles y el umbral que fija tu empresa; después, siempre contabilidad.',
                    'bullets' => [
                        'Si el jefe está ausente o no contesta, sube al siguiente',
                        'El dueño, respaldo de contabilidad',
                        'Cada decisión de contabilidad queda en la bitácora',
                    ],
                    'shot' => 'expenses-04-requests',
                    'alt' => 'Las solicitudes por paso',
                    'caption' => 'Las solicitudes por paso',
                ],
                [
                    'kicker' => 'Tablero',
                    'title' => 'Lo entregado, lo comprobado y lo vencido',
                    'text' => 'RH y contabilidad ven cuánto se entregó, cuánto se comprobó y qué anticipo pasó su plazo sin comprobarse.',
                    'bullets' => [
                        'Pestaña de vencidos, con lo que se resolvió',
                        'Facturas canceladas o no encontradas en el SAT',
                        'CSV para tu contabilidad',
                    ],
                    'shot' => 'expenses-01-dashboard',
                    'alt' => 'El tablero de gastos',
                    'caption' => 'El tablero de gastos',
                ],
            ],
            'beforeAfterTitle' => 'Del sobre de tickets al gasto comprobado',
            'beforeAfter' => [
                [
                    'before' => 'Tickets en un sobre al final del viaje',
                    'after' => 'Cada comprobante, subido al momento',
                ],
                [
                    'before' => 'Facturas a otro nombre o usadas dos veces',
                    'after' => 'RFC de la empresa y folio único, revisados al subir',
                ],
                [
                    'before' => 'Anticipos que nadie cierra',
                    'after' => 'Plazo, recordatorio y pestaña de vencidos',
                ],
                [
                    'before' => 'Aprobaciones perdidas en el correo',
                    'after' => 'La línea de mando del organigrama',
                ],
            ],
            'audience' => [
                [
                    'who' => 'La persona que gasta',
                    'title' => 'Pide y comprueba desde su celular',
                    'text' => 'Y ve en qué paso va su solicitud y quién la tiene.',
                ],
                [
                    'who' => 'Jefes',
                    'title' => 'Aprueban lo de su gente',
                    'text' => 'Desde su portal, con la solicitud completa.',
                ],
                [
                    'who' => 'Contabilidad',
                    'title' => 'Revisa comprobante por comprobante',
                    'text' => 'Libera, acepta o rechaza con su motivo y registra el pago.',
                ],
            ],
            'privacy' => [
                'title' => 'El motivo de un gasto no llega a Humi ni a los registros',
                'items' => [
                    [
                        'title' => 'Cada descarga queda',
                        'text' => 'Abrir un comprobante desde el panel queda en la bitácora.',
                    ],
                    [
                        'title' => 'Decisiones con nombre',
                        'text' => 'Lo que decide contabilidad, o el dueño en su lugar, queda registrado.',
                    ],
                    [
                        'title' => 'Humi cuenta, no lee',
                        'text' => 'Humi ve conteos y montos, nunca quién pidió ni el motivo.',
                    ],
                    [
                        'title' => 'Nadie aprueba lo suyo',
                        'text' => 'Ni como jefe ni como contabilidad. Si el dueño es el único que aprueba, lo suyo queda en la bitácora.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'question' => '¿Humetría paga los reembolsos?',
                    'answer' => 'No. Humetría no mueve dinero: contabilidad paga por sus medios y registra el pago en la plataforma.',
                ],
                [
                    'question' => '¿Qué pasa si el SAT no responde?',
                    'answer' => 'El estado ante el SAT solo informa. Si no contesta se vuelve a consultar durante dos días; nunca impide comprobar ni aprobar.',
                ],
                [
                    'question' => '¿Se puede comprobar sin factura?',
                    'answer' => 'Sí, con foto o PDF del recibo. La partida queda marcada no deducible y tu política puede ponerle tope.',
                ],
                [
                    'question' => '¿Qué pasa con un anticipo que no se comprueba?',
                    'answer' => 'Al vencer su plazo queda en «Vencidos» y contabilidad registra qué se hizo: devolución, descuento por nómina o registro como ingreso de la persona.',
                ],
            ],
            'related' => [
                [
                    'key' => 'org_chart',
                    'why' => 'Cada solicitud llega a su jefe directo.',
                ],
                [
                    'key' => 'leave',
                    'why' => 'Si el jefe está de vacaciones, la solicitud sube al siguiente.',
                ],
                [
                    'key' => 'onboarding',
                    'why' => 'El expediente de ingreso guarda la cuenta para nómina de cada persona.',
                ],
            ],
            'film' => [
                'name' => 'humetria-expenses',
                'title' => 'Gastos y viáticos en Humetría',
                'description' => 'La persona pide un anticipo o un reembolso desde su celular y su jefe lo aprueba según el organigrama; contabilidad revisa cada comprobante, con la factura leída en cuanto se sube, y queda registrado lo entregado, lo aceptado y lo que sobró o faltó de cada anticipo. La plataforma no mueve dinero.',
                'duration' => 24,
                'uploaded' => '2026-12-03',
            ],
        ];
    }
}

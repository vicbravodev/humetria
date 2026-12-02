<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Catálogo comercial
|--------------------------------------------------------------------------
|
| Una entrada por versión del catálogo; cada suscripción guarda la versión con la que se cotizó, así que publicar una
| nueva nunca cambia lo que ya se pactó. Todo importe va en centavos enteros de la moneda (nunca flotantes) y todo
| porcentaje en enteros. Los precios negociados no viven aquí: van en la suscripción.
|
| Tarifas y mínimos del handoff de monetización v1.0: Jornada $39 (mínimo $1,990), Cumplimiento $49 (mínimo $2,990) e
| Integral $99 (mínimo $4,990) por persona al mes. Desde v2 (2026-11-26) no hay Enterprise: Integral, el plan más completo, trae
| además el inicio de sesión único (SSO) de las personas de RH. La implementación asistida y el acompañamiento mensual no son de
| ningún plan: se cotizan y se pactan a mano como cargos de la suscripción (AddCharge), la implementación de una sola vez y el
| acompañamiento recurrente. Compensación es un módulo de Integral; también se contrata sola, por cotización: se concede a la
| empresa como módulo (GrantModule) con su cargo recurrente. v1 se queda como estaba: cada suscripción guarda su versión.
|
*/

return [

    'currency' => 'MXN',

    /* La versión con la que se cotiza una suscripción nueva. */
    'current_version' => 'v2',

    /*
    | Lo que tiene una empresa sin suscripción (heredada o en prueba sin plan): la cuota del plan Integral, para no quitarle
    | nada que ya usaba. Una vez que tiene plan manda la cuota de su plan en el catálogo.
    */
    'unplanned_quotas' => ['assistant_tokens' => 2_000_000, 'email_campaign' => 500, 'storage_bytes' => 5_368_709_120, 'whatsapp' => 0],

    /*
    | WhatsApp: lo que Meta cobra por mensaje (la entrada vigente en la fecha del envío) y el margen de Humetria; el precio de la empresa es
    | costo × (1 + margen), y cada línea de uso guarda las dos cifras. Supuesto por confirmar (Victor, antes de la Fase 3): la tarifa de Meta
    | para plantillas UTILITY en México (0.17 MXN) y el margen (30 %); si ya la tiene, antes del commit 8.
    | La cuota mensual por plan está en `versions.{versión}.plans.{plan}.quotas.whatsapp` (supuesto por confirmar: 1000 mensajes); sin plan, 0.
    | Cada entrada es de una categoría de plantilla de Meta (UTILITY, MARKETING, AUTHENTICATION): un mensaje se cobra a la de la suya.
    */
    'whatsapp' => [
        'margin_percent' => 30,
        'costs' => [
            ['from' => '2026-07-01', 'currency' => 'MXN', 'unit_cost_micros' => 170_000, 'category' => 'UTILITY'],
            // Supuesto por confirmar (Victor): tarifa de marketing de Meta en México.
            ['from' => '2026-07-01', 'currency' => 'MXN', 'unit_cost_micros' => 750_000, 'category' => 'MARKETING'],
            // Supuesto por confirmar (Victor): tarifa de autenticación de Meta en México.
            ['from' => '2026-07-01', 'currency' => 'MXN', 'unit_cost_micros' => 170_000, 'category' => 'AUTHENTICATION'],
        ],
    ],

    /* Días antes del corte en que se avisa el próximo importe y la pérdida del descuento; días después de emitido en que un saldo se da por vencido. */
    'notice_days_before_cut' => 5,
    'overdue_after_days' => 15,

    /* Los discos de los módulos que guardan archivos (claves de config/filesystems.php); su ruta es {tipo}/{empresa}/…. Todos privados salvo las imágenes de la página de empleos. */
    'storage_disks' => ['telework_files', 'seating_files', 'intervention_files', 'disclosure_files', 'expense_files', 'recruitment_files', 'careers_images', 'onboarding_files'],

    /* Minutos que una reserva sin liquidar ni liberar se da por muerta (una respuesta de Humi dura menos de 6 minutos). */
    'reservation_ttl_minutes' => 30,

    'versions' => [

        'v1' => [
            'effective_on' => '2026-11-09',

            /* IVA: una línea aparte sobre el subtotal. */
            'vat_percent' => 16,

            /* Cada centro de trabajo más allá de los incluidos en el plan; no entra al descuento de canal. */
            'extra_center_cents' => 14_900,

            /* Con más personas que esto no hay tabla: se cotiza a mano (o rige un precio negociado). */
            'quotation_above' => ['direct' => 100, 'channel_compliance' => 250, 'channel_integral' => 250],

            /* Canal Cumplimiento: banda completa por plantilla. «Hasta N personas» => importe. */
            'channel_compliance_bands' => [50 => 249_000, 100 => 399_000, 250 => 799_000],

            /* Canal Integral: descuento sobre el importe directo, si la cuenta tiene suficientes empresas con Integral pagado
               (sin pruebas, y sin empresas suspendidas ni archivadas). */
            'channel_integral' => ['discount_percent' => 20, 'minimum_companies' => 3],

            'plans' => [
                'jornada' => [
                    'rate_cents' => 3_900,
                    'minimum_cents' => 199_000,
                    'included_centers' => 1,
                    'modules' => ['attendance', 'vacations', 'org_chart'],
                    'quotas' => ['assistant_tokens' => 250_000, 'email_per_seat' => 8, 'email_minimum' => 500, 'storage_bytes' => 5_368_709_120, 'whatsapp' => 1_000],
                ],
                'cumplimiento' => [
                    'rate_cents' => 4_900,
                    'minimum_cents' => 299_000,
                    'included_centers' => 2,
                    'modules' => ['nom035', 'nom037', 'seating', 'complaints', 'pulse', 'climate'],
                    'quotas' => ['assistant_tokens' => 500_000, 'email_per_seat' => 8, 'email_minimum' => 500, 'storage_bytes' => 5_368_709_120, 'whatsapp' => 1_000],
                ],
                'integral' => [
                    'rate_cents' => 9_900,
                    'minimum_cents' => 499_000,
                    'included_centers' => 3,
                    'modules' => ['attendance', 'vacations', 'org_chart', 'nom035', 'nom037', 'seating', 'complaints', 'pulse', 'climate', 'compensation', 'expenses'],
                    'quotas' => ['assistant_tokens' => 2_000_000, 'email_per_seat' => 8, 'email_minimum' => 500, 'storage_bytes' => 5_368_709_120, 'whatsapp' => 1_000],
                ],
                /*
                | Sindicato: una cuota fija al mes por sindicato, sea cual sea su número de agremiados, y solo Compensación. $1,990 al mes, confirmado
                | por Victor (2026-11-24); es el mínimo de Jornada, el plan más barato. Sin tarifa por persona ni centros (un sindicato no los
                | tiene), ni Humi, WhatsApp ni cuota de correo de campañas. El precio negociado lo sustituye, como en cualquier plan.
                */
                'sindicato' => [
                    'flat_cents' => 199_000,
                    'rate_cents' => 0,
                    'minimum_cents' => 0,
                    'included_centers' => 1,
                    'modules' => ['compensation'],
                    'quotas' => ['assistant_tokens' => 0, 'email_per_seat' => 8, 'email_minimum' => 500, 'storage_bytes' => 5_368_709_120, 'whatsapp' => 0],
                ],
                'enterprise' => [
                    'rate_cents' => 19_900,
                    'minimum_cents' => 999_000,
                    'included_centers' => 3,
                    'modules' => ['attendance', 'vacations', 'org_chart', 'nom035', 'nom037', 'seating', 'complaints', 'pulse', 'climate', 'compensation', 'expenses', 'sso'],
                    'quotas' => ['assistant_tokens' => 2_000_000, 'email_per_seat' => 8, 'email_minimum' => 500, 'storage_bytes' => 5_368_709_120, 'whatsapp' => 1_000],
                ],
            ],
        ],

        'v2' => [
            /* Sin Enterprise (Victor, 2026-11-26): Integral trae el SSO con la misma tarifa. El resto es v1 tal cual. */
            'effective_on' => '2026-11-26',

            /* IVA: una línea aparte sobre el subtotal. */
            'vat_percent' => 16,

            /* Cada centro de trabajo más allá de los incluidos en el plan; no entra al descuento de canal. */
            'extra_center_cents' => 14_900,

            /* Con más personas que esto no hay tabla: se cotiza a mano (o rige un precio negociado). */
            'quotation_above' => ['direct' => 100, 'channel_compliance' => 250, 'channel_integral' => 250],

            /* Canal Cumplimiento: banda completa por plantilla. «Hasta N personas» => importe. */
            'channel_compliance_bands' => [50 => 249_000, 100 => 399_000, 250 => 799_000],

            /* Canal Integral: descuento sobre el importe directo, si la cuenta tiene suficientes empresas con Integral pagado
               (sin pruebas, y sin empresas suspendidas ni archivadas). */
            'channel_integral' => ['discount_percent' => 20, 'minimum_companies' => 3],

            'plans' => [
                'jornada' => [
                    'rate_cents' => 3_900,
                    'minimum_cents' => 199_000,
                    'included_centers' => 1,
                    'modules' => ['attendance', 'vacations', 'org_chart', 'recruitment', 'onboarding'],
                    'quotas' => ['assistant_tokens' => 250_000, 'email_per_seat' => 8, 'email_minimum' => 500, 'storage_bytes' => 5_368_709_120, 'whatsapp' => 1_000],
                ],
                'cumplimiento' => [
                    'rate_cents' => 4_900,
                    'minimum_cents' => 299_000,
                    'included_centers' => 2,
                    'modules' => ['nom035', 'nom037', 'seating', 'complaints', 'pulse', 'climate', 'recruitment', 'onboarding'],
                    'quotas' => ['assistant_tokens' => 500_000, 'email_per_seat' => 8, 'email_minimum' => 500, 'storage_bytes' => 5_368_709_120, 'whatsapp' => 1_000],
                ],
                'integral' => [
                    'rate_cents' => 9_900,
                    'minimum_cents' => 499_000,
                    'included_centers' => 3,
                    'modules' => ['attendance', 'vacations', 'org_chart', 'nom035', 'nom037', 'seating', 'complaints', 'pulse', 'climate', 'compensation', 'expenses', 'recruitment', 'onboarding', 'sso'],
                    'quotas' => ['assistant_tokens' => 2_000_000, 'email_per_seat' => 8, 'email_minimum' => 500, 'storage_bytes' => 5_368_709_120, 'whatsapp' => 1_000],
                ],
                /*
                | Sindicato: una cuota fija al mes por sindicato, sea cual sea su número de agremiados, y solo Compensación. $1,990 al mes, confirmado
                | por Victor (2026-11-24); es el mínimo de Jornada, el plan más barato. Sin tarifa por persona ni centros (un sindicato no los
                | tiene), ni Humi, WhatsApp ni cuota de correo de campañas. El precio negociado lo sustituye, como en cualquier plan.
                */
                'sindicato' => [
                    'flat_cents' => 199_000,
                    'rate_cents' => 0,
                    'minimum_cents' => 0,
                    'included_centers' => 1,
                    'modules' => ['compensation'],
                    'quotas' => ['assistant_tokens' => 0, 'email_per_seat' => 8, 'email_minimum' => 500, 'storage_bytes' => 5_368_709_120, 'whatsapp' => 0],
                ],
            ],
        ],

    ],

];

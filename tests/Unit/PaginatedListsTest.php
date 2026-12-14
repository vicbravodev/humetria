<?php

declare(strict_types=1);

/*
 * A page never takes a list of records as an array (CLAUDE.md, «Listas»): an array prop is only a fixed catalog or a
 * short summary, each named here with why. A page that takes a Paginated prop is checked at runtime by
 * tests/Feature/PaginatedListsTest.php.
 */

/** "page:prop" => why it may be an array. */
const ARRAY_PROPS = [
    'organization/employees:genders' => 'catálogo fijo: el enum Gender',
    'organization/employees:staff_groups' => 'catálogo fijo: sindicalizado o confianza',
    'organization/employees:states' => 'catálogo fijo: las 32 entidades',
    'organization-signup/form:genders' => 'catálogo fijo: el enum Gender',
    'organization/org-chart:chain' => 'resumen corto: la cadena de mando de la persona enfocada, un nodo por nivel',
    'organization/signup-requests:genders' => 'catálogo fijo: las opciones de sexo (Gender)',
    'organization/org-chart-quality:issues' => 'catálogo fijo: los tres problemas de la línea de reporte (ReportingIssue), cada uno con su conteo',
    'tenancy/work-centers:states' => 'catálogo fijo: las 32 entidades',
    'tenancy/users:permissions' => 'catálogo fijo: los permisos de la plataforma (los Gate del código), uno por renglón',
    'tenancy/members:roles' => 'catálogo fijo: los roles que se pueden dar',
    'tenancy/invite-member:roles' => 'catálogo fijo: los roles que se pueden dar',
    'tenancy/member-permissions:groups' => 'catálogo fijo: los permisos del catálogo que la empresa puede dar, por herramienta (PermissionCatalog)',
    'tenancy/member-permissions:direct' => 'resumen corto: los nombres de permisos que la persona tiene guardados por su cuenta, a lo más los del catálogo (PermissionCatalog)',
    'tenancy/invite-member:groups' => 'catálogo fijo: los permisos del catálogo que la empresa puede dar, por herramienta (PermissionCatalog)',
    'tenancy/role-editor:templates' => 'catálogo fijo: las plantillas de Humetría que la cuenta da (cuatro a lo más)',
    'tenancy/role-editor:groups' => 'catálogo fijo: los permisos del catálogo que la empresa puede dar, por herramienta (PermissionCatalog)',
    'tenancy/roles:templates' => 'catálogo fijo: las plantillas de Humetría que la cuenta da (cuatro a lo más)',
    'tenancy/roles:groups' => 'catálogo fijo: los permisos del catálogo que la empresa puede dar, por herramienta (PermissionCatalog), para decir qué puede hacer cada rol',
    'sso/settings:domains' => 'resumen corto: los dominios de correo de la empresa, cinco a lo más (el formulario los topa)',
    'dashboard:norms' => 'catálogo fijo: las normas que la persona puede ver (NOM-035, NOM-037, Ley Silla), tres a lo más',
    'demos/index:board' => 'resumen corto: las cuatro etapas abiertas del embudo, cinco solicitudes a lo más cada una; el resto está en la lista paginada',
    'dashboard:urgencies' => 'resumen corto: lo que no puede esperar, cinco a lo más',
    'dashboard:week' => 'resumen corto: lo que vence en los próximos 7 días, cinco a lo más',
    'results/screenings:destinations' => 'catálogo fijo: los cinco destinos de una canalización, con su guion y su aviso',
    'tenancy/nom035-route:urgencies' => 'resumen corto: quienes esperan canalización en ese centro, un renglón por evaluación',
    'tenancy/nom035-route:rows' => 'catálogo fijo: los seis requisitos de la NOM-035 del centro, uno por etapa, solo conteos',
    'tenancy/nom035-inspection:missing' => 'catálogo fijo: los requisitos que faltan (6 a lo más)',
    'tenancy/nom035-inspection:ready' => 'catálogo fijo: los requisitos que se pueden mostrar (6 a lo más)',
    'campaigns/survey:instruments' => 'las guías que contesta una persona: tres a lo más',
    'seating/seats:kinds' => 'catálogo fijo: los cuatro tipos de asiento de la Quinta E',
    'seating/seats:uses' => 'catálogo fijo: en el puesto o en un área de descanso',
    'seating/seats:conditions' => 'catálogo fijo: buen estado, por reparar o fuera de servicio',
    'seating/seats:features' => 'catálogo fijo: las nueve características de la Quinta F',
    'seating/seats:shortfalls' => 'resumen corto: los puestos con menos asientos que personas a la vez de un centro',
    'seating/documents:kinds' => 'catálogo fijo: los cuatro tipos de documento',
    'seating/documents:incisos' => 'catálogo fijo: los diez incisos de la Quinta (A a J)',
    'seating/assessment:measureKinds' => 'catálogo fijo: los cinco tipos de medida de la Quinta G y «otra»',
    'seating/plan:kinds' => 'catálogo fijo: los cinco tipos de medida de la Quinta G y «otra»',
    'seating/plan:statuses' => 'catálogo fijo: planeada, en curso, hecha o cancelada',
    'seating/plan:owners' => 'resumen corto: las personas de la empresa que pueden responder por una medida',
    'seating/plan:withoutAgreement' => 'resumen corto: los puestos de un centro con asiento aparte y sin acuerdo de pausas, pocos',
    'seating/assessment:referrals' => 'resumen corto: las últimas diez canalizaciones de una persona, que tiene pocas',
    'seating/assessment:lacking' => 'resumen corto: lo que a la firma aún le falta (a lo más seis renglones de la Quinta C)',
    'seating/assessment:facts' => 'catálogo fijo: los once datos del registro de la Quinta C',
    'seating/assessment:conditions' => 'catálogo fijo: las siete condicionantes de la Quinta D con sus tres opciones del DOF',
    'seating/position:types' => 'catálogo fijo: los cuatro tipos de bipedestación',
    'seating/position:conditions' => 'catálogo fijo: las cinco condicionantes del puesto con sus tres opciones del DOF',
    'seating/center:sectors' => 'catálogo fijo: los cuatro sectores que declara un centro',
    'seating/center:requirements' => 'catálogo fijo: los trece requisitos del centro con su estado, solo conteos',
    'seating/center:tabs' => 'catálogo fijo: las ocho secciones del centro con su conteo',
    'seating/route:rows' => 'catálogo fijo: los trece requisitos del centro, cada uno en su etapa, solo conteos',
    'seating/inspection:missing' => 'catálogo fijo: los requisitos que faltan (13 a lo más)',
    'seating/inspection:ready' => 'catálogo fijo: los requisitos que se pueden mostrar (13 a lo más)',
    'seating/inspection:notApplicable' => 'resumen corto: una oración por motivo de los requisitos que no aplican (13 requisitos a lo más)',
    'leave/employee:types' => 'catálogo corto: los tipos de permiso de la empresa, para registrar una ausencia a la persona',
    'leave/policies:lawByYear' => 'catálogo fijo: los días de la ley del año 1 al 6, para la marca de referencia del comparador',
    'leave/index:toAnswer' => 'resumen corto: las cuatro solicitudes que esperan a RH, la que empieza primero arriba; el resto está a un clic en Solicitudes',
    'leave/index:next14' => 'resumen corto: cuántas personas están fuera cada uno de los próximos 14 días, un número por día',
    'leave/employee:periods' => 'resumen corto: los periodos de una persona, uno por aniversario',
    'leave/employee:statements' => 'resumen corto: las constancias anuales de una persona, una por periodo',
    'leave/policies:policyOptions' => 'catálogo corto: las políticas activas de la empresa, para elegir cuál sigue cada grupo',
    'expenses/index:categories' => 'catálogo corto: las categorías de gasto de la empresa, archivadas incluidas, para filtrar el tablero',
    'expenses/index:projects' => 'catálogo corto: los proyectos y clientes de la empresa, archivados incluidos, para filtrar el tablero',
    'expenses/index:groups' => 'resumen corto: cinco agrupaciones del tablero (centros, áreas, personas, categorías, proyectos), cada una con sus cinco primeros (DashboardPages::TOP)',
    'expenses/policies:categories' => 'catálogo corto: las categorías en uso de la empresa, para poner el tope de cada una',
    'leave/policy:floors' => 'catálogo fijo: los días que da la ley para cada año de servicio, de 1 a 60 (art. 76)',
    'leave/calendar:holidays' => 'catálogo corto: los festivos de un mes, para sombrear sus columnas',
    'leave/calendar:out' => 'resumen corto: cuántas personas están fuera cada día del mes, un número por día',
    'leave/portal:statements' => 'resumen corto: las constancias anuales que la persona aún no confirma, una por periodo',
    'leave/requests:types' => 'catálogo corto: los tipos de permiso de la empresa, para registrar uno a nombre de alguien',
    'leave/portal:periods' => 'resumen corto: los periodos con saldo de una persona',
    'leave/portal:types' => 'catálogo corto: los tipos de permiso de la empresa',
    'expenses/portal:categories' => 'catálogo corto: las categorías de gasto en uso de la empresa, para elegir la de cada concepto',
    'expenses/portal:attention' => 'resumen corto: lo que espera a la persona (un anticipo por comprobar o vencido, comprobantes por corregir, lo que le sobró), cinco a lo más (PortalPages::ATTENTION)',
    'expenses/portal:pending' => 'resumen corto: lo que la persona guarda para pedir después («Por enviar»), cincuenta a lo más (ExpenseDraft::MOST_PENDING)',
    'expenses/portal:openAdvances' => 'resumen corto: los anticipos entregados que la persona aún comprueba, a donde puede pasar un gasto guardado; uno a la vez, pues con uno abierto no pide otro (SubmitRequest, open_advance)',
    'expenses/portal:projects' => 'catálogo corto: los proyectos y clientes en uso de la empresa, para nombrar uno en la solicitud',
    'expenses/portal-request:lines' => 'resumen corto: los conceptos de una solicitud, veinte a lo más (PortalExpenseRequest::MOST_LINES), y los veinte de su comprobación (AddProofLine::MOST_LINES)',
    'expenses/portal-request:categories' => 'catálogo corto: las categorías de gasto en uso de la empresa, para elegir la de cada gasto de la comprobación',
    'expenses/request:lines' => 'resumen corto: los conceptos de una solicitud, veinte a lo más (PortalExpenseRequest::MOST_LINES), y los veinte de su comprobación (AddProofLine::MOST_LINES)',
    'expenses/request:reversals' => 'resumen corto: lo que contabilidad deshizo de sus decisiones en una solicitud (C-29), solo para contabilidad; una vez por aprobación y, por comprobante, una por cada revisión, cada una con su motivo',
    'expenses/request:approvals' => 'resumen corto: los pasos de una solicitud, uno por jefe de su cadena (seis niveles a lo más) y uno de contabilidad',
    'telework/settings:presets' => 'catálogo fijo: los periodos predefinidos de la Sección II (cuatro)',
    'telework/checklist:questions' => 'las preguntas de una versión de la lista: un instrumento, 122 en la base',
    'worker-access/notices:topics' => 'catálogo fijo: los temas de aviso del portal (NoticeTopic, a lo más ocho)',
    'telework/portal-checklist:questions' => 'las preguntas de una sección de la lista: un instrumento',
    'telework/checklist:requirements' => 'catálogo fijo: los requisitos del capítulo 7 y 5.1.1 (catorce)',
    'telework/documents:kinds' => 'catálogo fijo: los ocho tipos de documento de la norma, con sus incisos',
    'telework/committee:candidates' => 'quienes pueden integrar la Comisión: las personas de la empresa con rol de revisión (dueño, RH, Comisión), pocas',
    'telework/acknowledgements:committee' => 'resumen corto: los integrantes de la Comisión que confirman en el panel, pocos por centro',
    'telework/trainings:uncovered' => 'resumen corto: los temas del 8.1 sin cubrir en un centro, ocho a lo más',
    'telework/trainings:topics' => 'catálogo fijo: los ocho temas del numeral 8.1',
    'telework/trainings:modalities' => 'catálogo fijo: remota, presencial o mixta',
    'telework/center:rows' => 'catálogo fijo: los renglones de la tabla 10.3 (17)',
    'telework/inspection:missing' => 'catálogo fijo: los renglones de la tabla 10.3 que faltan (17 a lo más)',
    'telework/inspection:ready' => 'catálogo fijo: los renglones de la tabla 10.3 que se pueden mostrar (17 a lo más)',
    'telework/route:rows' => 'catálogo fijo: los renglones de la tabla 10.3 (17), cada uno en su etapa',
    'telework/route:accidents' => 'resumen corto: los avisos de accidente sin revisar de un centro, un renglón',
    'telework/queue:tasks' => 'resumen corto: lo que espera a la Comisión, dos renglones por cada uno de sus centros',
    'telework/queue:centers' => 'resumen corto: los centros donde se sienta la Comisión, con sus integrantes, pocos',
    'telework/notice:choices' => 'catálogo fijo: lo que se hizo por un accidente (NoticeAction, cinco)',
    'telework/write:questions' => 'las preguntas de un documento escrito con preguntas: un instrumento, ocho a lo más',
    'telework/write:sections' => 'catálogo fijo: las secciones de un documento escrito con preguntas, doce a lo más',
    'telework/write:items' => 'catálogo fijo: los incisos que pide el numeral del documento, doce a lo más',
    'telework/supporting-documents:documents' => 'catálogo fijo: los seis documentos de apoyo de la norma (5.3 a 5.14)',
    'compensation/benefit-create:kinds' => 'catálogo fijo: los cuatro modos de calcular una prestación (BenefitKind)',
    'compensation/benefit-create:frequencies' => 'catálogo fijo: diaria, mensual o anual',
    'compensation/benefit-create:groups' => 'catálogo fijo: sindicalizado o confianza',
    'compensation/benefit-create:sbc_integrations' => 'catálogo fijo: siempre, nunca o hasta un tope',
    'compensation/benefits:kinds' => 'catálogo fijo: los cuatro modos de calcular una prestación (BenefitKind)',
    'compensation/benefits:frequencies' => 'catálogo fijo: diaria, mensual o anual',
    'compensation/benefits:groups' => 'catálogo fijo: sindicalizado o confianza',
    'compensation/benefits:sbc_integrations' => 'catálogo fijo: siempre, nunca o hasta un tope',
    'compensation/scenario:assumptions' => 'catálogo fijo: los cinco supuestos del largo plazo (AssumptionKey)',
    'compensation/scenario:states' => 'catálogo fijo: las 32 entidades',
    'compensation/scenario-compare:scenarios' => 'resumen corto: de dos a cuatro escenarios comparados',
    'compensation/scenario-compare:rows' => 'resumen corto: un renglón por concepto del costo, menos de cuarenta',
    'compensation/scenario:horizons' => 'catálogo fijo: 3, 4 o 5 años',
    'compensation/scenario:others' => 'resumen corto: a lo más 4 escenarios activos para comparar el costo (OtherScenarios::LIMIT)',
    'complaints/handlers:handlers' => 'resumen corto: las personas que atienden quejas, pocas por empresa',
    'complaints/channel:coverage' => 'catálogo fijo: las seis opciones de «contra quién», cada una con quienes la reciben (pocas por empresa)',
    'complaints/channel:candidates' => 'quienes pueden ser designadas: las personas de la empresa con un rol que permite atender quejas, pocas',
    'complaints/evidence:coverage' => 'catálogo fijo: las seis opciones de «contra quién» con su conteo',
    'complaints/handlers:candidates' => 'quienes pueden ser designadas: las personas de la empresa con un rol que permite atender quejas, pocas',
    'complaints/show:access' => 'resumen corto: los nombres de quienes tienen asignado el caso, pocos',
    'complaints/show:resolutions' => 'catálogo fijo: las cinco resoluciones con que cierra quien atiende',
    'complaints/show:candidates' => 'resumen corto: las personas que podrían recibir el caso (pocas por empresa)',
    'complaints/index:types' => 'catálogo fijo: los tres tipos de queja, denuncia y aviso',
    'engagement/index:frequencies' => 'catálogo fijo: mensual o trimestral',
    'engagement/index:modes' => 'catálogo fijo: las tres modalidades del pulso',
    'engagement/index:howWeAre' => 'resumen corto: el índice de compromiso de las 4 olas más recientes de la empresa',
    'engagement/trend:waves' => 'resumen corto: a lo más 12 olas, por su mes, el eje común de las gráficas',
    'engagement/trend:series' => 'resumen corto: a lo más 12 olas por serie, y 13 series fijas (los índices, las mejoras vistas y los 10 temas)',
    'surveys/builder:allowedTypes' => 'catálogo fijo: los tipos de pregunta que admite el modo de la encuesta (QuestionType, once a lo más)',
    'surveys/index:openNow' => 'resumen corto: las aplicaciones abiertas ahora, cuatro a lo más (SurveyPages::OPEN_NOW); el resto está en cada encuesta',
    'surveys/index:templates' => 'catálogo fijo: las seis plantillas de Humetria (HumetriaTemplates)',
    'surveys/show:versions' => 'resumen corto: las versiones de una encuesta, una por cada vez que se cambió después de lanzarla',
    'surveys/new-application:fields' => 'catálogo corto: los campos de la versión que se aplica, unos cuantos (curso, instructor…)',
    'surveys/respondents:keyQuestions' => 'catálogo fijo: las dos preguntas de la versión que cada persona muestra en la lista',
    'surveys/show:people' => 'resumen corto: quien creó la encuesta y con quién se compartió, pocas personas',
    'engagement/show:sections' => 'catálogo fijo: las secciones de las 44 preguntas del banco (12 a lo más), las que contestarán las personas',
    'seating/dossier:rows' => 'expediente imprimible: documento completo para la inspección',
    'seating/dossier:documents' => 'expediente imprimible: documento completo para la inspección',
    'seating/dossier:links' => 'catálogo fijo: los cuatro enlaces de lo que se queda dentro de la aplicación',
    'telework/dossier:rows' => 'expediente imprimible: documento completo para la inspección',
    'telework/dossier:roster' => 'expediente imprimible: documento completo para la inspección',
    'telework/dossier:workplaces' => 'expediente imprimible: documento completo para la inspección',
    'telework/dossier:documents' => 'expediente imprimible: documento completo para la inspección',
    'telework/dossier:equipment' => 'expediente imprimible: documento completo para la inspección',
    'telework/dossier:trainings' => 'expediente imprimible: documento completo para la inspección',
    'telework/dossier:overdue' => 'expediente imprimible: documento completo para la inspección',
    'telework/center:tabs' => 'resumen corto: las secciones del centro con su conteo, seis a lo más',
    'campaigns/show:instruments' => 'resumen por guía de la evaluación: tres a lo más',
    'campaigns/show:standings' => 'conteos por situación: cinco',
    'campaigns/show:areas' => 'resumen por área del centro: un conteo por área, no personas',
    'campaigns/show:replacementPool' => 'conteos por género: tres a lo más',
    'results/show:items' => 'catálogo fijo: las preguntas de la guía, contadas (72 a lo más)',
    'results/report:durations' => 'catálogo fijo: las seis duraciones de un enlace',
    'results/report:levels' => 'catálogo fijo: los cinco niveles de riesgo',
    'results/shared-report:levels' => 'catálogo fijo: los cinco niveles de riesgo',
    'results/show:levels' => 'catálogo fijo: los cinco niveles de riesgo',
    'tenancy/plan:tools' => 'catálogo fijo de herramientas',
    'tenancy/audit:families' => 'catálogo fijo de familias de evento',
    'tenancy/company:limits' => 'resumen corto: los dos cupos del plan (personas y centros)',
    'tenancy/company:modules' => 'catálogo fijo: los nueve módulos del catálogo, cada uno con su estado',
    'tenancy/company:other_usage' => 'resumen fijo: correo de campañas, archivos y WhatsApp del mes (tres medidores)',
    'tenancy/index:staff' => 'el equipo de Humetría a quien se asigna una empresa: un puñado de personas, no registros que crecen',
    'announcements/index:kinds' => 'catálogo fijo: los cuatro tipos de aviso (AnnouncementKind)',
    'announcements/index:plans' => 'catálogo fijo: los planes del catálogo de cobranza, cinco',
    'attendance/punch:qrTypes' => 'catálogo fijo: las marcas (MarkType) que piden leer el QR del centro, cuatro a lo más',
    'billing/accounts:taxRegimes' => 'catálogo fijo del SAT: los regímenes fiscales (c_RegimenFiscal)',
    'billing/accounts:cfdiUses' => 'catálogo fijo del SAT: los usos de CFDI (c_UsoCFDI)',
    'billing/account:taxRegimes' => 'catálogo fijo del SAT: los regímenes fiscales (c_RegimenFiscal)',
    'billing/account:cfdiUses' => 'catálogo fijo del SAT: los usos de CFDI (c_UsoCFDI)',
    'billing/statement:lines' => 'las líneas de un estado de cuenta: un documento, pocas',
    'billing/statement:payments' => 'resumen corto: los pagos aplicados a un estado de cuenta, pocos',
    'billing/statement:adjustments' => 'resumen corto: los ajustes de un estado de cuenta, pocos',
    'recruitment/settings:emails' => 'catálogo fijo: los siete correos a candidatos (EmailTemplate)',
    'recruitment/vacancy:lanes' => 'resumen corto: las etapas del proceso de la vacante, quince a lo más (PipelineTemplateRequest las topa), cada una con su conteo y sus primeras cinco tarjetas; «Ver N más» trae las siguientes del servidor',
    'recruitment/vacancy:reasons' => 'catálogo corto: los motivos de rechazo activos de la empresa, para elegir uno',
    'recruitment/candidate:applications' => 'resumen corto: las postulaciones de una persona, una por vacante a la que se postuló',
    'recruitment/candidate:history' => 'resumen corto: los movimientos de una sola postulación y sus lecturas de la IA, uno por cambio de etapa',
    'recruitment/candidate:answers' => 'resumen corto: las respuestas de una postulación, una por pregunta de su vacante',
    'recruitment/candidate:cvs' => 'resumen corto: las versiones del CV de una persona, una por cada vez que lo mandó',
    'recruitment/candidate:reasons' => 'catálogo corto: los motivos de rechazo activos de la empresa, para elegir uno',
    'recruitment/candidate:interviews' => 'resumen corto: las entrevistas de una sola postulación, una por cada vez que se agendó',
    'recruitment/candidate:scorecards' => 'resumen corto: las evaluaciones enviadas de una postulación, una por entrevistador y entrevista',
    'recruitment/vacancy:sources' => 'catálogo corto: las fuentes activas de la empresa, para elegir de dónde llegó un candidato',
    'recruitment/privacy:blocked' => 'resumen corto: cuántos candidatos bloqueados se borran cada día, un renglón por día de los block_days del bloqueo (30 por omisión), sin nombres',
    'onboarding/file:documents' => 'resumen corto: los documentos de un expediente, uno por requisito del catálogo cuando se abrió, más el CV de la contratación',
    'recruitment/settings:careersPhotos' => 'resumen corto: las fotos del equipo de la página de empleos, seis a lo más (AddCareersPhoto las topa)',
];

/** Pages whose props are declared as an exported type in resources/js/types, not in the page: page => the type. */
const PAGE_PROP_TYPES = ['tenancy/role-editor' => 'RoleEditorProps', 'tenancy/company' => 'CompanyPage', 'recruitment/public/careers' => 'CareersBoardProps'];

/** The source of an exported props type of resources/js/types, so what the page takes through it is scanned too. */
function propsType(string $name): string
{
    foreach (glob(__DIR__.'/../../resources/js/types/*.ts') ?: [] as $types) {
        if (preg_match('/^export type '.$name.' = \{.*?^\};$/ms', (string) file_get_contents($types), $block) === 1) {
            return "\n".$block[0];
        }
    }

    return '';
}

/** @return array<string, string> page => its source */
function pageSources(): array
{
    $root = __DIR__.'/../../resources/js/pages/';
    $sources = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file instanceof SplFileInfo && str_ends_with($file->getPathname(), '.tsx')) {
            $page = substr($file->getPathname(), strlen($root), -strlen('.tsx'));
            $sources[$page] = (string) file_get_contents($file->getPathname()).propsType(PAGE_PROP_TYPES[$page] ?? '-');
        }
    }

    ksort($sources);

    return $sources;
}

it('gives no page a list of records as an array', function (): void {
    $found = [];

    foreach (pageSources() as $page => $source) {
        preg_match_all('/^\s+(\w+)\??: [^;=]*\[\](?: \| null)?;$/m', $source, $matches);

        foreach ($matches[1] as $prop) {
            $found[] = "{$page}:{$prop}";
        }
    }

    sort($found);
    $allowed = array_keys(ARRAY_PROPS);
    sort($allowed);

    expect($found)->toBe($allowed, 'An array prop that is not a fixed catalog or a short summary must be a Paginated<…> instead.');
});

it('checks at runtime every page that takes a paginated list', function (): void {
    $runtime = (string) file_get_contents(__DIR__.'/../Feature/PaginatedListsTest.php');
    $paginated = array_keys(array_filter(pageSources(), fn (string $source): bool => str_contains($source, 'Paginated<')));
    $unchecked = array_values(array_filter($paginated, fn (string $page): bool => ! str_contains($runtime, "'{$page}'")));

    expect($paginated)->not->toBeEmpty()
        ->and($unchecked)->toBe([], 'Pages with a Paginated prop missing from tests/Feature/PaginatedListsTest.php: '.implode(', ', $unchecked));
});

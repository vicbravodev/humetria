import type { FilmTiming } from '@/lib/film-chapters';

/** The tools Humetría offers, keyed as the demo form sends them (App\Modules\Demos\Enums\Tool). */
export type ToolKey =
    | 'nom_035'
    | 'nom_037'
    | 'ley_silla'
    | 'complaints'
    | 'compensation'
    | 'attendance'
    | 'leave'
    | 'org_chart'
    | 'engagement'
    | 'recruitment'
    | 'onboarding'
    | 'expenses';

/** A tool's narrated film under the shared `filmsUrl` (R2) (`{name}.webm`, `.mp4`, `.jpg`, and `-light` for the light theme): one chapter per label. */
export type ToolFilm = {
    name: string;
    /** When each chapter starts (the voice sets it) and how long the film runs; from video/voice/chapters.<id>.json. */
    timing: FilmTiming;
    chapters: readonly string[];
    /** What the film shows, for screen readers. */
    description: string;
};

export type LandingTool = {
    key: ToolKey;
    film: ToolFilm;
    name: string;
    /** What the tool is about, in two or three words. */
    hint: string;
    appliesTo: string;
    points: readonly string[];
    /** Recently added: its card and its place in the menu say «nueva». */
    isNew?: true;
};

export const TOOLS: readonly LandingTool[] = [
    {
        key: 'nom_035',
        film: {
            name: 'humetria-nom-035',
            timing: { starts: [0, 6.73, 13.77, 21.47], duration: 31.8 },
            chapters: ['Guías', 'Muestra', 'Invitaciones', 'Informe'],
            description:
                'RH elige un centro y la plataforma marca qué guías le tocan según su tamaño, sortea la muestra por género, envía un recordatorio a quien falta sin ver qué contestó nadie y genera el informe del numeral 7.7, con la canalización de la Guía I solo para personas autorizadas.',
        },
        name: 'NOM-035',
        hint: 'Factores de riesgo psicosocial',
        appliesTo: 'Todo centro de trabajo',
        points: [
            'Elige las guías según el tamaño de cada centro',
            'Calcula y sortea la muestra por género',
            'Invita a cada persona y recuerda a quien falta',
            'La Guía I (eventos traumáticos) solo la ve quien debe verla',
            'Arma el informe que pide la norma (numeral 7.7)',
        ],
    },
    {
        key: 'nom_037',
        film: {
            name: 'humetria-nom-037',
            timing: { starts: [0, 6, 12.4, 19.9], duration: 29.03 },
            chapters: ['Listado', 'Lista', 'Política', 'Verificación'],
            description:
                'RH agrega a una persona al listado de teletrabajo según su porcentaje de jornada, la persona contesta desde el celular la lista de verificación de su lugar de trabajo, RH arma y publica la política contestando preguntas y elige cada cuánto se verifica, con un aviso cuando un lugar está por vencer.',
        },
        name: 'NOM-037',
        hint: 'Teletrabajo',
        appliesTo: 'Quien teletrabaja más del 40 % de su jornada',
        points: [
            'Lleva el listado de personas en teletrabajo',
            'Cada persona contesta la lista de verificación de su lugar de trabajo desde el celular',
            'Arma la política y sus documentos contestando preguntas',
            'Avisa cuando toca una verificación periódica',
        ],
    },
    {
        key: 'ley_silla',
        film: {
            name: 'humetria-ley-silla',
            timing: { starts: [0, 6.5, 14.2, 21.23], duration: 29.5 },
            chapters: ['Puestos', 'Encuesta', 'Reglamento', 'Plan'],
            description:
                'RH registra un puesto que se hace de pie y dónde va su asiento, la persona contesta la encuesta confidencial desde su celular mientras RH solo ve porcentajes por grupo, un botón arma el texto propuesto del reglamento interior y RH sube la evidencia de una medida del plan de acción.',
        },
        name: 'Ley Silla',
        hint: 'Asientos y descansos',
        appliesTo: 'Todo patrón, en todo centro de trabajo',
        points: [
            'Registra qué puestos se hacen de pie',
            'Pregunta al personal, de forma confidencial',
            'Te sugiere qué escribir en tu reglamento interior',
            'Arma el plan de acción con la evidencia',
        ],
    },
    {
        key: 'complaints',
        film: {
            name: 'humetria-complaints',
            timing: { starts: [0, 7.7, 13.6, 19.93], duration: 28.43 },
            chapters: [
                'QR y anónima',
                'A quien toca',
                'Aviso discreto',
                'Seguimiento',
            ],
            description:
                'La persona escanea el cartel del centro y presenta su queja anónima desde el celular, la queja llega solo a quien le toca y nunca a RH si es contra RH, el aviso por correo trae solo conteos y la encargada pasa el caso a revisión mientras la persona ve el avance con su referencia.',
        },
        name: 'Buzón de quejas',
        hint: 'Quejas y denuncias',
        appliesTo: 'Toda tu gente, sin crear una cuenta',
        points: [
            'Cada queja llega a quien le toca, nunca a la persona señalada',
            'Se presenta desde el celular y puede ser anónima',
            'Enlace y cartel con código QR para cada centro',
            'El correo de aviso nunca cuenta de qué trata la queja',
        ],
    },
    {
        key: 'compensation',
        film: {
            name: 'humetria-compensation',
            timing: { starts: [0, 9.07, 15.8, 21.63], duration: 30.77 },
            chapters: ['Costea', 'Compara', 'Proyecta', 'Reporte'],
            description:
                'La persona elige un aumento del 6 % y lo costea con salario, prestaciones, IMSS, Infonavit e impuesto sobre nómina, compara la propuesta de la empresa con la del sindicato y la distancia entre ellas, proyecta el costo del primer año a cinco años y comparte el reporte con un enlace de solo lectura, todo con cifras de ejemplo.',
        },
        name: 'Compensación',
        hint: 'Revisión salarial y contractual',
        appliesTo: 'La empresa o el sindicato, cada uno con sus datos aparte',
        points: [
            'Calcula cuánto cuesta un aumento, con cargas e IMSS',
            'Compara escenarios y la distancia entre propuestas',
            'Proyecta el primer año y los siguientes',
            'Arma un reporte para compartir en la mesa',
        ],
    },
    {
        key: 'attendance',
        film: {
            name: 'humetria-attendance',
            timing: { starts: [0, 7.13, 14.33, 20.97], duration: 28.4 },
            chapters: ['Marca', 'Registro', 'Semana', 'Reporte'],
            description:
                'la persona escanea el código QR del centro o llega a la zona, marca desde su celular y confirma con su huella; el registro no se puede alterar y las correcciones se suman con su motivo; confirma su semana con los topes a la vista y RH genera con un botón el reporte para la autoridad.',
        },
        name: 'Registro de jornada',
        hint: 'Reloj checador y registro de jornada',
        appliesTo: 'Todo patrón, desde el 1 de enero de 2027',
        points: [
            'Cada persona marca entrada, pausas y salida desde su celular, sin correo ni contraseña',
            'Comprueba que marcó en el centro de trabajo, por ubicación o con código QR',
            'El registro no se puede alterar: las correcciones dejan rastro y cada persona confirma su semana',
            'Avisa los topes de jornada y de horas extra antes de rebasarlos',
            'Arma con un botón el reporte para la autoridad',
        ],
    },
    {
        key: 'leave',
        film: {
            name: 'humetria-leave',
            timing: { starts: [0, 6.5, 11.8, 17.33], duration: 26.4 },
            chapters: [
                'Saldo por ley',
                'Solicitar',
                'Jefe aprueba',
                'Evidencia',
            ],
            description:
                'La persona ve su saldo de vacaciones conforme a la ley y a la política de su empresa, elige sus días en el calendario de su portal y toca Solicitar; su jefe aprueba, la ausencia aparece en el calendario del equipo y el expediente guarda la solicitud y la constancia anual.',
        },
        name: 'Vacaciones y permisos',
        hint: 'Vacaciones, permisos y saldos',
        appliesTo: 'Toda la plantilla, con la política de cada empresa',
        points: [
            'Calcula el saldo de cada persona conforme a la Ley Federal del Trabajo o a tu política, si da más',
            'La persona solicita desde su portal y su jefe aprueba',
            'Muestra quién falta y cuándo, para planear la cobertura',
            'Guarda la evidencia que el patrón debe poder mostrar',
        ],
    },
    {
        key: 'org_chart',
        film: {
            name: 'humetria-org-chart',
            timing: { starts: [0, 5.83, 11.67, 17.33], duration: 26.07 },
            chapters: [
                'Organigrama',
                'Cargar archivo',
                'Baja de jefe',
                'Solo su gente',
            ],
            description:
                'RH abre el organigrama, que se dibuja a partir de quién reporta a quién, importa la línea de reporte desde el archivo de personal, da de baja a un jefe y reasigna a su equipo, y el jefe ve en su portal solo a quienes le reportan y aprueba sus solicitudes.',
        },
        name: 'Organigrama',
        hint: 'Quién reporta a quién',
        appliesTo: 'Empresas de cualquier tamaño, sin límite de niveles',
        points: [
            'Dibuja el organigrama a partir de quién reporta a quién',
            'Carga la línea de reporte desde tu archivo de personal',
            'Al dar de baja a un jefe, te pide reasignar a su equipo',
            'Cada jefe aprueba y ve solo a su gente',
        ],
    },
    {
        key: 'engagement',
        film: {
            name: 'humetria-engagement',
            timing: { starts: [0, 6.87, 14.37, 21.57], duration: 31.43 },
            chapters: ['Encuesta', 'Pulsos', 'Grupos ocultos', 'Comparar'],
            description:
                'La persona contesta la encuesta de clima y un pulso corto desde su enlace, y RH ve qué temas atender primero, los resultados por área con los grupos de menos de 5 respuestas ocultos y la comparación de una ola con la anterior y de un centro con otro, sin ninguna respuesta individual.',
        },
        name: 'Clima y pulso',
        hint: 'Clima laboral y pulso',
        appliesTo:
            'Toda la plantilla, con una encuesta de clima y pulsos cortos',
        points: [
            'Encuesta de clima con preguntas probadas: qué impulsa el compromiso y qué atender primero',
            'Preguntas rápidas para ver si las acciones están funcionando',
            'Nadie ve una respuesta individual: los grupos pequeños se ocultan',
            'Compara contra la medición anterior y un centro con otro',
        ],
    },
    {
        key: 'recruitment',
        isNew: true,
        // Provisional until the film is recorded (plan, task 6): its chapters.<id>.json replaces timing and chapters.
        film: {
            name: 'humetria-recruitment',
            timing: { starts: [0, 7, 14, 21], duration: 28 },
            chapters: ['Requisición', 'Vacante', 'Entrevista', 'Contratación'],
            description:
                'El jefe pide la plaza desde su portal, RH publica la vacante en la página de empleos de la empresa, cada entrevistador califica con el mismo kit y el candidato acepta la oferta desde su seguimiento.',
        },
        name: 'Reclutamiento',
        hint: 'Vacantes, candidatos y entrevistas',
        appliesTo: 'Toda vacante, de la requisición a la contratación',
        points: [
            'Publica tus vacantes en tu página de empleos y lleva a cada candidato por su proceso',
        ],
    },
    {
        key: 'onboarding',
        isNew: true,
        // Provisional until the film is recorded (plan, task 6): its chapters.<id>.json replaces timing and chapters.
        film: {
            name: 'humetria-onboarding',
            timing: { starts: [0, 7, 14, 21], duration: 28 },
            chapters: ['Expediente', 'Documentos', 'Revisión', 'Contrato'],
            description:
                'Se abre el expediente de la persona nueva, ella sube sus documentos desde su celular, RH acepta o rechaza cada uno con su motivo y arma el contrato del artículo 25, que la persona lee y acusa con su llave.',
        },
        name: 'Ingreso de personal',
        hint: 'Expediente y contrato de quien entra',
        appliesTo: 'Toda persona que entra, de la oferta a su primer día',
        points: [
            'La persona sube sus documentos desde su celular y el contrato del artículo 25 no se imprime con una fracción vacía',
        ],
    },
    {
        key: 'expenses',
        isNew: true,
        // Provisional until the film is recorded (plan, task 6): its chapters.<id>.json replaces timing and chapters.
        film: {
            name: 'humetria-expenses',
            timing: { starts: [0, 7, 14, 21], duration: 28 },
            chapters: ['Solicitud', 'Aprobación', 'Comprobante', 'Pago'],
            description:
                'La persona pide un anticipo desde su celular, su jefe lo aprueba según el organigrama, contabilidad lo libera, revisa cada comprobante con lo que se leyó de su factura y registra el pago.',
        },
        name: 'Gastos y viáticos',
        hint: 'Anticipos, reembolsos y CFDI',
        appliesTo:
            'Quien gasta en nombre de la empresa, su jefe y contabilidad',
        points: [
            'Anticipos y reembolsos que aprueba el jefe y revisa contabilidad, con la factura leída al subirla',
        ],
    },
];

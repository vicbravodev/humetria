import { ladder, manage, none, view } from '@/lib/permission-area-levels';
import type { PermissionArea } from '@/lib/permission-area-levels';
import {
    ONBOARDING_AREA,
    RECRUITMENT_AREA,
} from '@/lib/permission-areas-hiring';

export type {
    AreaExtra,
    AreaLevel,
    PermissionArea,
} from '@/lib/permission-area-levels';

const NOM035_VIEW = [
    'view-nom035-route',
    'view-interventions',
    'view-disclosure',
];

/**
 * The groups of the sidebar, in its order (docs/superpowers/specs/2026-11-29-menu-por-area-design.md). «Empresa» has no
 * area of its own: work centers share one with employees, under Personas, and users and roles are the owner's alone.
 */
export const SECTIONS = [
    { key: 'general', label: 'General' },
    { key: 'people', label: 'Personas' },
    { key: 'talent', label: 'Talento' },
    { key: 'time', label: 'Tiempo' },
    { key: 'pay', label: 'Pagos' },
    { key: 'compliance', label: 'Cumplimiento' },
    { key: 'listening', label: 'Escucha' },
];

/**
 * The areas, in the sidebar's order. Their permissions are written down in tests/Fixtures/permissions/areas.json too:
 * permission-areas.test.ts holds this list to that file and PermissionAreasTest (PHP) holds the file to the catalog.
 */
export const AREAS: PermissionArea[] = [
    {
        key: 'dashboard',
        section: 'general',
        label: 'Panel',
        short: 'Panel',
        levels: [
            none,
            view(['view-dashboard'], 'Ve el resumen de la empresa.'),
        ],
        extras: [],
    },
    {
        key: 'assistant',
        section: 'general',
        label: 'Humi, el asistente',
        short: 'Humi',
        levels: [
            none,
            {
                key: 'use',
                label: 'Usar',
                phrase: 'Conversa con Humi.',
                permissions: ['use-assistant'],
                summary: 'conversa con Humi',
            },
        ],
        extras: [],
    },
    {
        key: 'organization',
        section: 'people',
        label: 'Centros de trabajo y empleados',
        short: 'Centros de trabajo y empleados',
        levels: [
            none,
            view(
                ['view-work-centers'],
                'Consulta los centros de trabajo y su situación.',
            ),
            manage(
                ['view-work-centers', 'manage-organization'],
                'Crea y edita centros, áreas, empleados y niveles.',
            ),
        ],
        extras: [],
    },
    {
        key: 'org-chart',
        section: 'people',
        label: 'Organigrama',
        short: 'Organigrama',
        levels: ladder('org-chart', {
            view: 'Consulta el organigrama.',
            manage: 'Edita las líneas de reporte.',
        }),
        extras: [],
    },
    ONBOARDING_AREA,
    {
        key: 'worker-access',
        section: 'people',
        label: 'Acceso de trabajadores',
        short: 'Acceso de trabajadores',
        levels: ladder('worker-access', {
            view: 'Ve quién tiene acceso a su portal.',
            manage: 'Invita y restablece el acceso al portal.',
        }),
        extras: [],
    },
    RECRUITMENT_AREA,
    {
        key: 'attendance',
        section: 'time',
        label: 'Asistencia',
        short: 'Asistencia',
        levels: ladder('attendance', {
            view: 'Consulta marcas, horarios y correcciones.',
            manage: 'Gestiona checadores, zonas, horarios y correcciones.',
        }),
        extras: [],
    },
    {
        key: 'vacations',
        section: 'time',
        label: 'Vacaciones',
        short: 'Vacaciones',
        levels: ladder('vacations', {
            view: 'Consulta saldos y solicitudes.',
            manage: 'Aprueba solicitudes y ajusta políticas y saldos.',
        }),
        extras: [],
    },
    {
        key: 'compensation',
        section: 'pay',
        label: 'Compensación',
        short: 'Compensación',
        levels: ladder('compensation', {
            view: 'Consulta prestaciones, salarios y escenarios.',
            manage: 'Edita prestaciones, salarios y escenarios.',
        }),
        extras: [],
    },
    {
        key: 'expenses',
        section: 'pay',
        label: 'Gastos',
        short: 'Gastos',
        levels: ladder('expenses', {
            view: 'Consulta anticipos, reembolsos y comprobaciones.',
            manage: 'Configura niveles, topes y plazos, y exporta.',
        }),
        extras: [
            {
                permission: 'approve-expenses-accounting',
                label: 'Aprobar como contabilidad',
                summary: 'aprueba gastos como contabilidad',
            },
        ],
    },
    {
        key: 'nom035',
        section: 'compliance',
        label: 'NOM-035',
        short: 'NOM-035',
        levels: [
            none,
            view(
                NOM035_VIEW,
                'Consulta la ruta, las evaluaciones, el programa y la difusión.',
            ),
            manage(
                [
                    ...NOM035_VIEW,
                    'manage-campaigns',
                    'manage-interventions',
                    'manage-disclosure',
                ],
                'Lanza evaluaciones, registra acciones y publica documentos.',
            ),
        ],
        extras: [
            {
                permission: 'view-trauma-screenings',
                label: 'Ver tamizajes de la Guía I (lista de personas a canalizar)',
                summary: 've los tamizajes de la Guía I',
            },
        ],
    },
    {
        key: 'telework',
        section: 'compliance',
        label: 'NOM-037, teletrabajo',
        short: 'NOM-037',
        levels: ladder('telework', {
            view: 'Consulta teletrabajadores y su lista de verificación.',
            manage: 'Gestiona teletrabajadores, documentos y comité.',
        }),
        extras: [
            {
                permission: 'review-workplaces',
                label: 'Revisar los espacios de trabajo de las personas',
                summary: 'revisa espacios de teletrabajo',
            },
        ],
    },
    {
        key: 'seating',
        section: 'compliance',
        label: 'Ley Silla',
        short: 'Ley Silla',
        levels: ladder('seating', {
            view: 'Consulta asientos, evaluaciones y medidas.',
            manage: 'Gestiona asientos, medidas y encuestas.',
        }),
        extras: [
            {
                permission: 'assess-seating',
                label: 'Evaluar el riesgo de los puestos',
                summary: 'evalúa el riesgo de Ley Silla',
            },
        ],
    },
    {
        key: 'climate',
        section: 'listening',
        label: 'Clima laboral',
        short: 'Clima laboral',
        levels: ladder('climate', {
            view: 'Consulta encuestas y resultados.',
            manage: 'Crea y lanza encuestas de clima.',
        }),
        extras: [],
    },
    {
        key: 'pulse',
        section: 'listening',
        label: 'Pulso',
        short: 'Pulso',
        levels: ladder('pulse', {
            view: 'Consulta encuestas y resultados.',
            manage: 'Crea y lanza encuestas de pulso.',
        }),
        extras: [],
    },
    {
        key: 'surveys',
        section: 'listening',
        label: 'Encuestas',
        short: 'Encuestas',
        levels: ladder('surveys', {
            view: 'Consulta las encuestas propias y compartidas, con sus resultados.',
            manage: 'Crea, lanza y comparte encuestas.',
        }),
        extras: [
            {
                permission: 'view-all-surveys',
                label: 'Ver todas las encuestas de la empresa',
                summary: 've todas las encuestas',
            },
        ],
    },
    {
        key: 'complaints',
        section: 'listening',
        label: 'Canal de quejas',
        short: 'el canal de quejas',
        levels: [
            none,
            {
                key: 'handle',
                label: 'Atender',
                phrase: 'Da seguimiento a las quejas que le asignen.',
                permissions: ['handle-complaints'],
                summary: 'atiende quejas asignadas',
            },
            manage(
                ['handle-complaints', 'manage-complaint-channel'],
                'Configura el canal, designa a quien atiende y da seguimiento a sus quejas.',
            ),
        ],
        extras: [],
    },
];

/** What each template of Humetría is for, in a few words, for the cards a new role starts from. */
export const TEMPLATE_HINTS: Partial<Record<string, string>> = {
    hr: 'Administra todo menos los usuarios',
    viewer: 'Ve todo, no cambia nada',
    committee: 'Teletrabajo, Ley Silla y quejas',
    complaints: 'Solo atiende quejas',
    accounting: 'Ve gastos y los aprueba como contabilidad',
    recruiter: 'Vacantes, candidatos y ofertas',
};

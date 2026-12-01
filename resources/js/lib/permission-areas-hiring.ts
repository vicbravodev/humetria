import { manage, none, view } from '@/lib/permission-area-levels';
import type { PermissionArea } from '@/lib/permission-area-levels';

/** Reclutamiento, the one area of «Talento». */
export const RECRUITMENT_AREA: PermissionArea = {
    key: 'recruitment',
    section: 'talent',
    label: 'Reclutamiento',
    short: 'Reclutamiento',
    levels: [
        none,
        view(['view-recruitment'], 'Consulta vacantes y métricas.'),
        manage(
            ['view-recruitment', 'manage-vacancies'],
            'Crea y publica vacantes, requisiciones y ofertas.',
        ),
    ],
    extras: [
        {
            permission: 'review-candidates',
            label: 'Revisar candidatos (su CV y su ficha)',
            summary: 'revisa candidatos',
        },
        {
            permission: 'approve-requisitions',
            label: 'Aprobar requisiciones de personal',
            summary: 'aprueba requisiciones',
        },
        {
            permission: 'approve-offers',
            label: 'Aprobar ofertas antes de enviarlas',
            summary: 'aprueba ofertas',
        },
        {
            permission: 'manage-recruitment-settings',
            label: 'Configurar reclutamiento (aviso de privacidad, retención y plantillas)',
            summary: 'configura reclutamiento',
        },
        {
            permission: 'manage-candidate-privacy',
            label: 'Atender la privacidad de candidatos (solicitudes ARCO)',
            summary: 'atiende la privacidad de candidatos',
        },
    ],
};

/** Ingreso, under «Personas»: the onboarding that follows a hire. */
export const ONBOARDING_AREA: PermissionArea = {
    key: 'onboarding',
    section: 'people',
    label: 'Ingreso',
    short: 'Ingreso',
    levels: [
        none,
        view(['view-onboarding'], 'Consulta el avance de cada ingreso.'),
    ],
    extras: [
        {
            permission: 'review-onboarding-documents',
            label: 'Revisar los documentos de cada persona nueva (aceptar o rechazar)',
            summary: 'revisa los documentos de ingreso',
        },
        {
            permission: 'manage-onboarding-settings',
            label: 'Configurar los documentos que se piden al ingresar',
            summary: 'configura los documentos de ingreso',
        },
    ],
};

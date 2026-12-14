/** What «Enlaces de alta» and its requests write to the audit trail, as the trail reads it (spread into lib/audit.ts). */
export const SIGNUP_AUDIT_LABELS: Record<string, string> = {
    'signup_link.created': 'Enlace de alta creado',
    'signup_link.closed': 'Enlace de alta cerrado',
    'signup_request.approved': 'Solicitud de alta aprobada',
    'signup_request.rejected': 'Solicitud de alta rechazada',
    'signup_request.purged': 'Solicitudes de alta borradas a los 30 días',
};

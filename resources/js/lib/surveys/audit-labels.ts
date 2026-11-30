/** The events Encuestas writes to the audit trail, as the trail reads them (spread into lib/audit.ts). */
export const SURVEYS_AUDIT_LABELS: Record<string, string> = {
    'surveys.shared': 'Encuesta compartida',
    'surveys.unshared': 'Encuesta dejada de compartir',
    'surveys.application_launched': 'Aplicación de encuesta lanzada',
    'surveys.application_closed': 'Aplicación de encuesta cerrada',
    'surveys.respondents_viewed': 'Respuestas por persona vistas',
    'surveys.exported': 'Resultados de encuesta exportados',
    'surveys.results_viewed': 'Resultados de encuesta consultados',
    'surveys.texts_viewed': 'Textos de encuesta consultados',
    'surveys.kiosk_started': 'Modo tableta abierto',
};

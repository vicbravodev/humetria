/** The events Asistencia writes to the audit trail, as the trail reads them (spread into lib/audit.ts). */
export const ATTENDANCE_AUDIT_LABELS: Record<string, string> = {
    'attendance.kiosk_revoked': 'Quiosco de asistencia revocado',
    'attendance.week_disputed': 'Semana de asistencia disputada',
    'attendance.week_dispute_resolved': 'Objeción de semana resuelta por RH',
    'attendance.kiosk_reissued': 'Quiosco de asistencia reemitido',
    'attendance.week_confirmed': 'Semana de asistencia confirmada',
    'attendance.kiosk_renamed': 'Quiosco de asistencia renombrado',
    'attendance.kiosk_issued': 'Quiosco de asistencia emitido',
    'attendance.kiosk_punch_changed':
        'Marcar con gafete y PIN en una pantalla, cambiado',
    'attendance.badge_issued': 'Gafete emitido',
    'attendance.badge_reissued': 'Gafete repuesto',
    'attendance.badge_revoked': 'Gafete revocado',
    'attendance.badge_pin_cleared': 'PIN del gafete borrado',
    'attendance.policy_saved': 'Política de asistencia guardada',
    'attendance.correction_resolved': 'Corrección de asistencia resuelta',
    'attendance.mark_corrected': 'Marca de asistencia corregida',
    'attendance.mark_added': 'Marca de asistencia agregada por RH',
    'attendance.location_viewed': 'Ubicación de una marca consultada por RH',
    'attendance.zone_saved': 'Zona de asistencia guardada',
    'attendance.center_mode_saved': 'Modo de marcaje del centro guardado',
    'attendance.center_rules_saved': 'Reglas propias del centro guardadas',
    'attendance.center_rules_allowed': 'Permiso de reglas por centro cambiado',
    'attendance.week_reopened': 'Semana de asistencia reabierta',
    'attendance.offline_mark_accepted': 'Marca sin conexión recibida',
    'attendance.offline_mark_reviewed': 'Marca sin conexión verificada',
    'attendance.report_exported': 'Reporte de asistencia exportado',
    'attendance.schedule_saved': 'Horario de asistencia guardado',
    'attendance.person_centers_saved':
        'Centros donde también marca una persona guardados',
    'attendance.self_approved':
        'Decisión del dueño sobre su propio registro de asistencia',
};

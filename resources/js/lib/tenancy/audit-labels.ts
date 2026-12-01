/** What a company's brand writes to the audit trail (Configuración › Marca), as the trail reads it (spread into lib/audit.ts). */
export const BRAND_AUDIT_LABELS: Record<string, string> = {
    'tenant.logo_updated': 'Logo cambiado',
    'tenant.logo_removed': 'Logo quitado',
    'tenant.logo_dark_updated': 'Logo oscuro cambiado',
    'tenant.logo_dark_removed': 'Logo oscuro quitado',
    'tenant.brand_color_updated': 'Acento cambiado',
    'tenant.app_icon_updated': 'Ícono de la app cambiado',
    'tenant.app_icon_removed': 'Ícono de la app quitado',
    'tenant.app_short_name_updated': 'Nombre de la app cambiado',
    'tenant.mail_sender_updated': 'Remitente del correo cambiado',
    'tenant.reply_to_requested': 'Correo de respuesta por confirmar',
    'tenant.reply_to_confirmed': 'Correo de respuesta confirmado',
    'tenant.reply_to_removed': 'Correo de respuesta quitado',
};

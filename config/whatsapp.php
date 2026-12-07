<?php

declare(strict_types=1);

/*
 * WhatsApp (Cloud API de Meta): un número central de Humetría, plantillas UTILITY y algunas que Meta tomó como MARKETING, solo salida.
 * docs/superpowers/specs/2026-11-18-whatsapp-channel.md. Cada valor marcado "Supuesto por confirmar (Victor)" es un supuesto.
 */
/*
 * The templates Meta has approved (checked 2026-12-03), the ones it took as MARKETING included. proof_code_v1 is registered but
 * not in Meta: it stays out until Meta approves it, and the proof code goes by mail.
 */
$approved = [
    'survey_invite_v1',
    'seating_invite_v1',
    'engagement_invite_v1',
    'survey_reminder_v1',
    'engagement_reminder_v1',
    'engagement_invite_v2',
    'seating_invite_v2',
    'trauma_invite_v1',
    'custom_survey_invite_anonymous_v1',
    'custom_survey_invite_identified_v1',
    'custom_survey_reminder_anonymous_v1',
    'custom_survey_reminder_identified_v1',
    'custom_survey_extended_v1',
    'leave_decision_v1',
    'leave_to_decide_v1',
    'policy_to_confirm_v1',
    'engagement_feedback_v1',
    'seating_risks_v1',
    'seating_questions_v1',
    'telework_invite_v1',
    'telework_reminder_v1',
    'telework_answered_v1',
    'support_waiting_v1',
    'attendance_correction_v1',
    'attendance_mark_corrected_v1',
    'attendance_dispute_answered_v1',
    'attendance_missing_exit_v1',
    'attendance_week_to_confirm_v1',
    // Listed by the owner's decision (2026-12-05) while Meta still reviews it: until approved, its sends fail and go by mail.
    'attendance_overtime_v1',
    'leave_days_granted_v1',
    'leave_days_expiring_v1',
    'expense_to_approve_v1',
    'expense_rejected_v1',
    'expense_advance_released_v1',
    'expense_proof_due_v1',
    'expense_proof_overdue_v1',
    'expense_receipt_rejected_v1',
    'expense_approved_v1',
    'expense_paid_v1',
    'expense_return_due_v1',
    'expense_settled_v1',
    'onboarding_documents_v1',
    'onboarding_documents_reminder_v1',
    'onboarding_document_rejected_v1',
    'contract_to_acknowledge_v1',
    'first_day_reminder_v1',
    'application_update_v1',
    'interview_scheduled_v1',
    'interview_rescheduled_v1',
    'interview_cancelled_v1',
    'interview_reminder_v1',
    'offer_sent_v1',
    'offer_expiring_v1',
    'worker_invite_v1',
    'worker_invite_v2',
    'access_link_v1',
    'key_registered_v1',
    'demo_followup_v1',
    'demo_resume_v1',
    'team_new_message_v1',
];

return [
    // The function does not exist in this deployment while false (the null gateway). Operated by Victor in Dokploy.
    'enabled' => (bool) env('WHATSAPP_ENABLED', false),

    // Emergency stop: no WhatsApp message leaves for any company; the function stays on.
    'paused' => (bool) env('WHATSAPP_PAUSED', false),

    'base_url' => 'https://graph.facebook.com',

    // Verificado en el sandbox el 2026-11-18: v23.0 responde 200 (envío, números, plantillas); la página de Meta ya muestra v25.0.
    'api_version' => env('WHATSAPP_API_VERSION', 'v23.0'),

    'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),

    // The secret of the Meta app signs every webhook body. During a rotation both the current and the previous one are accepted.
    'app_secrets' => array_values(array_filter([env('WHATSAPP_APP_SECRET'), env('WHATSAPP_APP_SECRET_PREVIOUS')])),
    'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),

    'language' => 'es_MX',

    'templates' => [
        // The invitation to the portal (WorkerAccess): v2, approved by Meta as UTILITY on 2026-11-30 (v1 was taken as MARKETING).
        'worker_invite_v2' => (bool) env('WHATSAPP_WORKER_INVITE', false),
        // The templates that may go out by WhatsApp (Messaging's TemplateCatalog): the ones Meta approved, those it took as MARKETING
        // included, and those WHATSAPP_TEMPLATES_ENABLED adds (comma separated) once Meta approves one, without waiting for a deploy.
        // A template out of this list goes by mail.
        'enabled' => [
            ...$approved,
            ...array_values(array_filter(array_map(trim(...), explode(',', (string) env('WHATSAPP_TEMPLATES_ENABLED', ''))))),
        ],
    ],
    'timeout_seconds' => 10,

    // A received file of a conversation (up to 100 MB) is streamed to disk: it gets its own timeout, and the send one to connect.
    'download_timeout_seconds' => (int) env('WHATSAPP_DOWNLOAD_TIMEOUT_SECONDS', 120),

    // The hosts where Meta keeps the received files: the token goes only to https addresses whose host ends in one of these.
    'media_hosts' => ['.fbsbx.com', '.facebook.com', '.whatsapp.net'],

    // Supuesto por confirmar (Victor, antes de la Fase 2 (c)): sends a second, against the limit of the number.
    'max_per_second' => (int) env('WHATSAPP_MAX_PER_SECOND', 20),

    // Supuesto por confirmar (Victor, antes de la Fase 3): messages a day per company.
    'daily_cap_per_company' => (int) env('WHATSAPP_DAILY_CAP_PER_COMPANY', 1000),

    // Supuesto por confirmar (Victor, antes de la Fase 3): messages a month for the whole platform.
    'platform_monthly_cap' => (int) env('WHATSAPP_PLATFORM_MONTHLY_CAP', 20000),

    // Supuesto por confirmar (Victor, antes de la Fase 3): the automatic pause when blocks and spam reports pile up.
    'auto_pause' => [
        'failure_rate_percent' => 5,
        'minimum_messages' => 50,
        'window_minutes' => 60,
    ],

    // The words the owner accepts (approved by Victor, 2026-11-30). A new version pauses the WhatsApp of every company until its
    // owner accepts it again (Messaging's ChannelRules); the demo accepts it again each time a session is staged.
    'consent' => [
        'version' => '2026-12-01',
        'text' => 'Declaro que las personas cuyo celular {empresa} registra en Humetría aceptaron recibir por WhatsApp, desde el número de Humetría, las invitaciones a sus encuestas y los avisos de sus trámites (asistencia, vacaciones, gastos, documentos y nuevo ingreso), y que pueden darse de baja respondiendo STOP.',
    ],
    // Approved by Victor (2026-11-30): the answers of service to a STOP and to an ALTA or START. Free text inside the 24 hours that
    // the person's own message opens; not a template, not metered, not charged. Meta's policy asks to honor a STOP always.
    'replies' => [
        'opted_out' => 'A partir de hoy no recibirá mensajes por WhatsApp de Humetría. Para volver a recibirlos, responda ALTA.',
        'opted_in' => 'A partir de hoy volverá a recibir por este número los mensajes de sus encuestas y trámites. Para darse de baja, responda STOP.',
        // The STOP and the ALTA of a conversation (someone who asked for a demo) that opted out of no company.
        'chat_closed' => 'Listo, ya no te escribiremos sobre tu demo. Si cambias de opinión, responde ALTA.',
        'chat_reopened' => 'Listo, retomamos la conversación sobre tu demo.',
    ],

    'cost_notice' => 'WhatsApp tiene costo adicional: cada mensaje aceptado se cobra en tu estado de cuenta a {precio} más IVA; los avisos e invitaciones que Meta clasifica como marketing, a {precio_marketing} más IVA.',
];

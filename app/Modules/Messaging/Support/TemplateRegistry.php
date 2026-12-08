<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Support;

use App\Modules\Messaging\Contracts\TemplateCatalog;
use App\Modules\Messaging\Data\NoticeTemplate;
use App\Modules\Messaging\Enums\TemplateCategory;
use App\Modules\Tenancy\Data\NoticeTopic;
use InvalidArgumentException;

/**
 * The templates Humetria sends, in code: Meta approves them, the app does not. Texts are the ones approved in
 * `2026-11-18-whatsapp-templates.md`; variables are named and their examples are the ones the catalog gives.
 */
final class TemplateRegistry implements TemplateCatalog
{
    private const string FOOTER = 'Humetria';

    /** The footer as submitted from 2026-11-26 on; the older templates keep theirs until Victor submits them again. */
    private const string ACCENTED_FOOTER = 'Humetría';

    private const array EXAMPLES = [
        'empresa' => 'Industrias Ejemplo',
        'fecha_limite' => 'viernes 20 de noviembre',
        'fecha' => 'lunes 16 de noviembre',
        'minutos' => '15',
        'dias' => '14',
        'monto' => '$2,500.00',
        'forma' => 'descuento por nómina',
        'cuantos' => '3',
        'vacante' => 'Operador de montacargas',
        'hora' => '10:30',
        'nombre' => 'Laura',
    ];

    /** The example of the code in the short address of a notice (`/m/{code}`), as submitted. */
    private const string CODE_EXAMPLE = 'a1b2c3';

    /** @var array<string, TemplateDefinition|AuthenticationTemplate>|null */
    private ?array $templates = null;

    public function get(string $key): TemplateDefinition|AuthenticationTemplate
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("Unknown WhatsApp template [{$key}].");
    }

    public function enabled(string $key): bool
    {
        return isset($this->all()[$key]) && in_array($key, config()->array('whatsapp.templates.enabled'), true);
    }

    public function notice(string $key): NoticeTemplate
    {
        $template = $this->all()[$key] ?? null;

        if (! $template instanceof TemplateDefinition || $template->topic === null) {
            throw new InvalidArgumentException("WhatsApp template [{$key}] is not a notice with a topic.");
        }

        return new NoticeTemplate($key, $template->topic, $template->mandatory, $this->enabled($key));
    }

    /** The category Meta gave a template; UTILITY for a delivery that names none or a key no longer registered. */
    public function categoryOf(?string $key): TemplateCategory
    {
        if ($key === null || ! isset($this->all()[$key])) {
            return TemplateCategory::Utility;
        }

        return $this->all()[$key]->category;
    }

    /** The template of an invitation type (an InvitationReference constant). */
    public function forInvitation(string $invitationType): TemplateDefinition
    {
        $template = $this->get(match ($invitationType) {
            'campaign_participant' => 'survey_invite_v1',
            'engagement_invitation' => 'engagement_invite_v2',
            // v4 carries the short code for the app (Victor, 2026-12-08); v2 until Meta approves it and it is enabled.
            'worker_access_link' => $this->enabled('worker_invite_v4') ? 'worker_invite_v4' : 'worker_invite_v2',
            'survey_invitation_anonymous' => 'custom_survey_invite_anonymous_v1',
            'survey_invitation_identified' => 'custom_survey_invite_identified_v1',
            default => throw new InvalidArgumentException("No WhatsApp template for invitation type [{$invitationType}]."),
        });

        return $template instanceof TemplateDefinition ? $template : throw new InvalidArgumentException("[{$template->key}] is not an invitation template.");
    }

    /** @return array<string, TemplateDefinition|AuthenticationTemplate> */
    public function all(): array
    {
        return $this->templates ??= $this->indexed([...$this->surveys(), ...$this->portalNotices(), ...$this->expenses(), ...$this->onboarding(), ...$this->candidates(), ...$this->access(), ...$this->demos()]);
    }

    /** @return list<TemplateDefinition> */
    private function surveys(): array
    {
        $language = config()->string('whatsapp.language');
        $greeting = 'Hola, buen día. Le escribimos de parte de {{empresa}}.';
        $privacy = TemplateButton::fixedUrl('Aviso de privacidad', route('privacy-notice'));
        $stop = TemplateButton::quickReply(TemplateButton::OPT_OUT_LABEL);
        $link = fn (string $text, string $route): TemplateButton => TemplateButton::urlWithVariable($text, $this->base($route), 'abc123');
        $invite = fn (string $route): array => [$link('Contestar ahora', $route), $privacy, $stop];
        $reminder = fn (string $what): string => "Hola, buen día. Le recordamos que su {$what} de {{empresa}} sigue pendiente. Puede contestarla hasta el {{fecha_limite}}. Su enlace sigue siendo personal.";

        return [
            $this->template('survey_invite_v1', $language, "{$greeting} Como parte de la NOM-035, tiene pendiente contestar una evaluación sobre su trabajo. Es confidencial y puede hacerlo hasta el {{fecha_limite}}. Su enlace es personal y solo sirve una vez.", 'Su evaluación de la NOM-035', $invite('survey.show')),
            // Meta took seating and engagement v1 as MARKETING; nothing sends them since v2 (UTILITY) replaced them.
            $this->template('seating_invite_v1', $language, "{$greeting} Como parte de la Ley Silla, queremos saber cómo son los asientos y las pausas en su trabajo. Son unos minutos y puede contestar hasta el {{fecha_limite}}. Su enlace es personal y solo sirve una vez.", 'Encuesta sobre su puesto de trabajo', $invite('survey.show'), category: TemplateCategory::Marketing),
            $this->template('engagement_invite_v1', $language, "{$greeting} Queremos saber cómo le va en su trabajo con esta encuesta anónima: nadie verá sus respuestas individuales. Tiene hasta el {{fecha_limite}} para contestarla y su enlace es personal.", 'Encuesta anónima de clima', $invite('engagement.survey.show'), category: TemplateCategory::Marketing),
            $this->template('survey_reminder_v1', $language, $reminder('evaluación'), null, [$link('Continuar', 'survey.show'), $stop]),
            $this->template('engagement_reminder_v1', $language, $reminder('encuesta anónima'), null, [$link('Continuar', 'engagement.survey.show'), $stop]),
            // Submitted on 2026-11-28 as notices, not invitations (the _v1 of seating and engagement were taken as MARKETING).
            $this->template('engagement_invite_v2', $language, 'Hola, buen día. {{empresa}} le envió una encuesta anónima de clima laboral. Tiene hasta el {{fecha_limite}} para contestarla. Su enlace es personal y nadie verá sus respuestas individuales.', null, $invite('engagement.survey.show'), self::ACCENTED_FOOTER),
            $this->template('seating_invite_v2', $language, 'Hola, buen día. {{empresa}} le envió la encuesta de Ley Silla sobre los asientos y las pausas de su puesto. Tiene hasta el {{fecha_limite}} para contestarla. Su enlace es personal y solo sirve una vez.', null, $invite('survey.show'), self::ACCENTED_FOOTER),
            $this->template('trauma_invite_v1', $language, 'Hola, buen día. {{empresa}} le pide contestar un cuestionario confidencial sobre su trabajo. Puede hacerlo hasta el {{fecha_limite}}. Su enlace es personal y solo sirve una vez.', null, $invite('survey.show'), self::ACCENTED_FOOTER, TemplateCategory::Marketing),
            // The surveys a company writes: never their name nor a question (a chat is not private), only what the mode means.
            $this->template('custom_survey_invite_anonymous_v1', $language, "{$greeting} Tiene una encuesta anónima pendiente: nadie verá sus respuestas individuales. Puede contestarla hasta el {{fecha_limite}} y su enlace es personal.", null, $invite('surveys.respond.show'), self::ACCENTED_FOOTER),
            $this->template('custom_survey_invite_identified_v1', $language, "{$greeting} Tiene una encuesta pendiente. Sus respuestas llevan su nombre. Puede contestarla hasta el {{fecha_limite}} y su enlace es personal.", null, $invite('surveys.respond.show'), self::ACCENTED_FOOTER),
            // Submitted on 2026-11-28 (levantamiento, D): they resend the same token, as invitations; last, so the indexes stay.
            $this->template('custom_survey_reminder_anonymous_v1', $language, $reminder('encuesta anónima'), null, [$link('Continuar', 'surveys.respond.show'), $stop], self::ACCENTED_FOOTER),
            $this->template('custom_survey_reminder_identified_v1', $language, 'Hola, buen día. Le recordamos que su encuesta de {{empresa}} sigue pendiente. Sus respuestas llevan su nombre. Puede contestarla hasta el {{fecha_limite}}. Su enlace sigue siendo personal.', null, [$link('Continuar', 'surveys.respond.show'), $stop], self::ACCENTED_FOOTER),
            $this->template('custom_survey_extended_v1', $language, 'Hola, buen día. {{empresa}} amplió el plazo de su encuesta pendiente. Ahora puede contestarla hasta el {{fecha_limite}} con el mismo enlace personal.', null, [$link('Contestar', 'surveys.respond.show'), $stop], self::ACCENTED_FOOTER),
        ];
    }

    /**
     * The notices that open the worker's portal. Their button opens the short address of the page (`/m/{code}`, WorkerAccess),
     * since Meta's URL variable goes only at the end and the portal has the company's slug in the middle.
     *
     * @return list<TemplateDefinition>
     */
    private function portalNotices(): array
    {
        $notice = $this->notifying(...);

        return [
            $notice('leave_decision_v1', '{{empresa}} ya respondió su solicitud del {{fecha}}. Puede verla en su portal.', 'Ver respuesta', NoticeTopic::Leave),
            $notice('leave_to_decide_v1', 'Tiene una solicitud de su equipo en {{empresa}} que le toca responder. Puede hacerlo en su portal.', 'Responder', NoticeTopic::Approvals, mandatory: true),
            $notice('policy_to_confirm_v1', '{{empresa}} publicó su política de prevención y necesita que confirme que la leyó. Puede leerla y dar su acuse en su página.', 'Leer y confirmar', NoticeTopic::Documents, mandatory: true),
            $notice('engagement_feedback_v1', '{{empresa}} publicó lo que hará a partir de la encuesta de clima. Puede leerlo en su página.', 'Leer', NoticeTopic::SurveyResults, category: TemplateCategory::Marketing),
            $notice('seating_risks_v1', '{{empresa}} ya evaluó su puesto de trabajo. Puede leer el resultado y confirmar que se lo explicaron en su página.', 'Ver resultado', NoticeTopic::Documents, mandatory: true),
            $notice('seating_questions_v1', '{{empresa}} quiere hacerle dos preguntas sobre su trabajo de pie. Contestar es voluntario y toma un minuto.', 'Contestar', NoticeTopic::Documents, mandatory: true, category: TemplateCategory::Marketing),
            $notice('telework_invite_v1', '{{empresa}} le pide completar su lista de verificación de teletrabajo. Puede hacerlo en su portal.', 'Completar lista', NoticeTopic::Documents, mandatory: true, category: TemplateCategory::Marketing),
            $notice('telework_reminder_v1', 'Tiene pendientes en su portal de teletrabajo de {{empresa}}. Puede revisarlos cuando guste.', 'Ver pendientes', NoticeTopic::Documents, mandatory: true, category: TemplateCategory::Marketing),
            $notice('telework_answered_v1', '{{empresa}} respondió el aviso que usted envió. El detalle solo se ve en su portal.', 'Ver respuesta', NoticeTopic::Documents, mandatory: true, optOut: false),
            $notice('support_waiting_v1', '{{empresa}} le dejó un aviso en su portal personal. Solo usted puede verlo.', 'Ver aviso', NoticeTopic::Wellbeing, mandatory: true, optOut: false, category: TemplateCategory::Marketing),
            $notice('attendance_correction_v1', '{{empresa}} respondió su solicitud de corrección de asistencia. Puede verla en su portal.', 'Ver respuesta', NoticeTopic::Attendance),
            $notice('attendance_mark_corrected_v1', '{{empresa}} corrigió una marca de su asistencia del {{fecha}}. Puede revisarla en su portal.', 'Ver mi semana', NoticeTopic::Attendance),
            $notice('attendance_dispute_answered_v1', '{{empresa}} respondió la objeción que hizo a su semana de asistencia. Puede verla en su portal.', 'Ver respuesta', NoticeTopic::Attendance, mandatory: true, optOut: false),
            $notice('attendance_missing_exit_v1', 'No quedó registrada su salida del {{fecha}} en {{empresa}}. Si salió, puede pedir la corrección en su portal.', 'Pedir corrección', NoticeTopic::Attendance),
            $notice('attendance_week_to_confirm_v1', 'Su semana de asistencia en {{empresa}} está lista para que la confirme. Puede revisarla en su portal.', 'Confirmar semana', NoticeTopic::Attendance),
            $notice('leave_days_granted_v1', 'Ya tiene {{dias}} días de vacaciones disponibles en {{empresa}}. Puede consultarlos y pedirlos en su portal.', 'Ver mis vacaciones', NoticeTopic::Leave, category: TemplateCategory::Marketing),
            $notice('leave_days_expiring_v1', 'Tiene {{dias}} días de vacaciones en {{empresa}} que vencen el {{fecha}}. Puede pedirlos en su portal.', 'Ver mis vacaciones', NoticeTopic::Leave),
            // Reglas de horas extra: submitted to Meta on 2026-12-05.
            $notice('attendance_overtime_v1', '{{empresa}} revisó horas extra de su registro de asistencia. Puede ver la respuesta en su portal.', 'Ver mi semana', NoticeTopic::Attendance),
            // The statement of art. 81 RH sends to whoever already has a key (Leave, criterio C-10). Submitted on 2026-12-05.
            $notice('leave_statement_ready_v1', 'Su constancia de vacaciones en {{empresa}} está lista. Puede revisarla y confirmar de recibida en su portal.', 'Ver mi constancia', NoticeTopic::Leave),
        ];
    }

    /**
     * Expenses (levantamiento, E): the button goes to the person's or the boss's expenses in the portal, not to the request.
     *
     * @return list<TemplateDefinition>
     */
    private function expenses(): array
    {
        $notice = $this->notifying(...);

        return [
            $notice('expense_to_approve_v1', 'Tiene una solicitud de gastos de su equipo en {{empresa}} por {{monto}} que le toca responder. Puede hacerlo en su portal.', 'Responder', NoticeTopic::Approvals, mandatory: true),
            $notice('expense_rejected_v1', '{{empresa}} rechazó su solicitud de gastos por {{monto}}. El motivo está en su portal.', 'Ver solicitud', NoticeTopic::Expenses),
            $notice('expense_advance_released_v1', '{{empresa}} liberó su anticipo de {{monto}}. Guarde sus comprobantes; tiene hasta el {{fecha}} para comprobarlo.', 'Ver mi anticipo', NoticeTopic::Expenses),
            $notice('expense_proof_due_v1', 'Su anticipo de {{monto}} en {{empresa}} debe comprobarse a más tardar el {{fecha}}. Puede subir sus comprobantes en su portal.', 'Subir comprobantes', NoticeTopic::Expenses),
            $notice('expense_proof_overdue_v1', 'Venció el plazo para comprobar su anticipo de {{monto}} en {{empresa}}. Si tiene sus comprobantes, súbalos cuanto antes en su portal.', 'Ver mi anticipo', NoticeTopic::Expenses, mandatory: true, optOut: false),
            $notice('expense_receipt_rejected_v1', '{{empresa}} rechazó un comprobante de su solicitud de gastos. Puede reemplazarlo o quitarlo en su portal; su solicitud sigue abierta.', 'Ver comprobante', NoticeTopic::Expenses),
            $notice('expense_approved_v1', '{{empresa}} aprobó {{monto}} de su reembolso. Le avisaremos cuando quede pagado.', 'Ver solicitud', NoticeTopic::Expenses),
            $notice('expense_paid_v1', '{{empresa}} registró el pago de su reembolso por {{monto}}. Puede ver el detalle en su portal.', 'Ver solicitud', NoticeTopic::Expenses),
            // Meta was shown another amount here.
            $notice('expense_return_due_v1', 'Tiene que devolver {{monto}} de su anticipo en {{empresa}}. Los detalles están en su portal.', 'Ver mi anticipo', NoticeTopic::Expenses, mandatory: true, optOut: false, examples: ['monto' => '$350.00']),
            $notice('expense_settled_v1', 'Su anticipo de {{monto}} en {{empresa}} quedó liquidado por {{forma}}. Puede ver el detalle en su portal.', 'Ver mi anticipo', NoticeTopic::Expenses),
        ];
    }

    /**
     * New hires (levantamiento, F): every one is mandatory, an entry has its paperwork and its first day.
     *
     * @return list<TemplateDefinition>
     */
    private function onboarding(): array
    {
        $notice = $this->notifying(...);

        return [
            $notice('onboarding_documents_v1', 'Para completar su ingreso a {{empresa}}, suba sus documentos en su portal.', 'Subir documentos', NoticeTopic::Onboarding, mandatory: true),
            $notice('onboarding_documents_reminder_v1', 'Le faltan {{cuantos}} documentos para completar su ingreso a {{empresa}}. Puede subirlos en su portal.', 'Subir documentos', NoticeTopic::Onboarding, mandatory: true),
            $notice('onboarding_document_rejected_v1', '{{empresa}} necesita otra versión de uno de sus documentos de ingreso. El motivo está en su portal.', 'Ver documento', NoticeTopic::Onboarding, mandatory: true),
            $notice('contract_to_acknowledge_v1', '{{empresa}} le pide leer su contrato y firmar el acuse en su portal.', 'Leer contrato', NoticeTopic::Onboarding, mandatory: true, optOut: false),
            $notice('first_day_reminder_v1', 'Le recordamos que su primer día en {{empresa}} es el {{fecha}}. Si tiene dudas, consulte su portal.', 'Ver mi portal', NoticeTopic::Onboarding, mandatory: true),
        ];
    }

    /**
     * Candidates (levantamiento, F): only with their own checkbox; a rejection never goes by WhatsApp, only «hay novedades».
     *
     * @return list<TemplateDefinition>
     */
    private function candidates(): array
    {
        $notice = $this->notifying(...);

        return [
            $notice('application_update_v1', 'Hay novedades sobre su postulación a {{vacante}} en {{empresa}}. Puede consultarlas con su enlace.', 'Ver mi postulación', NoticeTopic::Recruitment),
            $notice('interview_scheduled_v1', '{{empresa}} le invita a una entrevista para {{vacante}} el {{fecha}} a las {{hora}}. Los detalles y la invitación para su calendario están en su correo y en su enlace.', 'Ver detalles', NoticeTopic::Recruitment),
            $notice('interview_rescheduled_v1', 'Cambió la fecha de su entrevista para {{vacante}} en {{empresa}}: ahora es el {{fecha}} a las {{hora}}. Los detalles están en su enlace.', 'Ver detalles', NoticeTopic::Recruitment),
            $notice('interview_cancelled_v1', '{{empresa}} canceló su entrevista para {{vacante}} del {{fecha}}. Le avisaremos si hay una nueva fecha.', 'Ver detalles', NoticeTopic::Recruitment),
            $notice('interview_reminder_v1', 'Le recordamos su entrevista para {{vacante}} en {{empresa}} mañana a las {{hora}}. Los detalles están en su enlace.', 'Ver detalles', NoticeTopic::Recruitment),
            $notice('offer_sent_v1', '{{empresa}} le envió una propuesta para {{vacante}}. Puede responderla antes del {{fecha}} desde su enlace personal.', 'Ver propuesta', NoticeTopic::Recruitment),
            $notice('offer_expiring_v1', 'Su propuesta para {{vacante}} en {{empresa}} vence el {{fecha}}. Puede responderla con su enlace.', 'Ver propuesta', NoticeTopic::Recruitment),
        ];
    }

    /**
     * A notice with a topic: the greeting, the button to its short address and, unless it is a mandatory one without it, the opt-out.
     *
     * @param  array<string, string>  $examples  the examples Meta was shown when they differ from EXAMPLES
     */
    private function notifying(string $key, string $body, string $button, NoticeTopic $topic, bool $mandatory = false, bool $optOut = true, TemplateCategory $category = TemplateCategory::Utility, array $examples = []): TemplateDefinition
    {
        $after = $optOut ? [TemplateButton::quickReply(TemplateButton::OPT_OUT_LABEL)] : [];

        return $this->portalButton($key, "Hola, buen día. {$body}", $button, $after, $category, $topic, $mandatory, $examples);
    }

    /** @return list<TemplateDefinition|AuthenticationTemplate> */
    private function access(): array
    {
        $language = config()->string('whatsapp.language');
        $short = fn (string $text): TemplateButton => TemplateButton::urlWithVariable($text, $this->base('worker.link.short'), 'abc123');

        return [
            // Submitted to Meta on 2026-11-26: the button opens the short route of the one-use link, which ends in the token. Meta took
            // v1 as MARKETING; the portal invitation sends v2, approved as UTILITY (2026-11-30). v1 stays registered, as submitted.
            $this->template('worker_invite_v1', $language, 'Hola, buen día. {{empresa}} le invita a crear su acceso personal al portal. El enlace es personal y solo sirve una vez.', null, [$short('Crear mi acceso')], self::ACCENTED_FOOTER, TemplateCategory::Marketing),
            $this->template('worker_invite_v2', $language, 'Hola, buen día. {{empresa}} dio de alta su acceso al portal de personal. Para activarlo, abra su enlace personal; solo sirve una vez.', null, [$short('Activar mi acceso')], self::ACCENTED_FOOTER),
            // The same invitation with the short code of the link («K7Q4-MP2X»), for whoever opens it in the app; never at the end of the body.
            // Meta rejected v3 (2026-12-08, INCORRECT_CATEGORY: naming the app read as promotion); it stays registered as submitted.
            $this->template('worker_invite_v3', $language, 'Hola, buen día. {{empresa}} dio de alta su acceso al portal de personal. Para activarlo, abra su enlace personal o, si usa la app de Humetría, escriba el código {{codigo}}. Sirve una sola vez.', null, [$short('Activar mi acceso')], self::ACCENTED_FOOTER, examples: ['codigo' => 'K7Q4-MP2X']),
            $this->template('worker_invite_v4', $language, 'Hola, buen día. {{empresa}} dio de alta su acceso al portal de personal. Para activarlo, abra su enlace personal o escriba el código {{codigo}} donde se lo pidan. Sirve una sola vez.', null, [$short('Activar mi acceso')], self::ACCENTED_FOOTER, examples: ['codigo' => 'K7Q4-MP2X']),
            // Submitted with the short address of the portal too; they go by mail only: a page code cannot carry a one-use link
            // or the signed «No fui yo» without becoming a credential.
            $this->portalButton('access_link_v1', 'Hola, buen día. Este es el enlace que pidió para entrar a su portal de {{empresa}}. Solo sirve una vez y vence en {{minutos}} minutos.', 'Entrar al portal', []),
            $this->portalButton('key_registered_v1', 'Hola, buen día. Se registró una llave de acceso nueva en su portal de {{empresa}}. Si no fue usted, avísenos.', 'No fui yo', []),
            new AuthenticationTemplate('proof_code_v1', $language),
        ];
    }

    /**
     * The demo conversations (submitted to Meta on 2026-12-02): to whoever asked for a demo, and to the team when they write back.
     * Approved (checked 2026-12-03). Meta took team_new_message_v1, submitted as UTILITY, as MARKETING.
     *
     * @return list<TemplateDefinition>
     */
    private function demos(): array
    {
        $language = config()->string('whatsapp.language');
        $schedule = TemplateButton::quickReply('Elegir horario');
        $stop = TemplateButton::quickReply(TemplateButton::OPT_OUT_LABEL);

        return [
            $this->template('demo_followup_v1', $language, 'Hola {{nombre}}, recibimos tu solicitud de demo de Humetría para {{empresa}}. ¿Cuándo te gustaría agendarla? Elige una opción o escríbenos aquí.', null, [$schedule, TemplateButton::quickReply('Prefiero una llamada'), $stop], self::ACCENTED_FOOTER),
            $this->template('demo_resume_v1', $language, 'Hola {{nombre}}, queremos retomar tu solicitud de demo de Humetría para {{empresa}}. ¿Todavía te interesa agendarla?', null, [$schedule, $stop], self::ACCENTED_FOOTER, TemplateCategory::Marketing),
            $this->template('team_new_message_v1', $language, 'Tienes un mensaje nuevo de {{empresa}} en la consola de Humetría. Entra para contestarlo.', null, [], self::ACCENTED_FOOTER, TemplateCategory::Marketing),
        ];
    }

    /**
     * A notice whose button opens the short address of a page of the portal (`/m/{code}`), with the accented footer.
     *
     * @param  list<TemplateButton>  $after  the buttons after the link
     * @param  array<string, string>  $examples
     */
    private function portalButton(string $key, string $body, string $button, array $after, TemplateCategory $category = TemplateCategory::Utility, ?NoticeTopic $topic = null, bool $mandatory = false, array $examples = []): TemplateDefinition
    {
        $link = TemplateButton::urlWithVariable($button, $this->base('worker.notice.short'), self::CODE_EXAMPLE);

        return $this->template($key, config()->string('whatsapp.language'), $body, null, [$link, ...$after], self::ACCENTED_FOOTER, $category, $topic, $mandatory, $examples);
    }

    /**
     * @param  list<TemplateButton>  $buttons
     * @param  array<string, string>  $examples  the examples Meta was shown for this template, over EXAMPLES
     */
    private function template(string $key, string $language, string $body, ?string $header, array $buttons, string $footer = self::FOOTER, TemplateCategory $category = TemplateCategory::Utility, ?NoticeTopic $topic = null, bool $mandatory = false, array $examples = []): TemplateDefinition
    {
        $used = [...self::variablesIn($body), ...self::variablesIn($header ?? '')];

        return new TemplateDefinition(
            key: $key,
            language: $language,
            body: $body,
            examples: [...array_intersect_key(self::EXAMPLES, array_flip($used)), ...$examples],
            header: $header,
            footer: $footer,
            buttons: $buttons,
            category: $category,
            topic: $topic,
            mandatory: $mandatory,
        );
    }

    /** @return list<string> */
    private static function variablesIn(string $text): array
    {
        preg_match_all('/\{\{([^{}]*)\}\}/', $text, $matches);

        return $matches[1];
    }

    /**
     * @param  list<TemplateDefinition|AuthenticationTemplate>  $templates
     * @return array<string, TemplateDefinition|AuthenticationTemplate>
     */
    private function indexed(array $templates): array
    {
        $byKey = [];

        foreach ($templates as $template) {
            $byKey[$template->key] = $template;
        }

        return $byKey;
    }

    /** The route's URL with `{{1}}` where the token goes (Meta's variable of the button). */
    private function base(string $routeName): string
    {
        return str_replace('PLACEHOLDER', '{{1}}', route($routeName, 'PLACEHOLDER'));
    }
}

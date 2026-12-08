<?php

declare(strict_types=1);

use App\Modules\Messaging\Enums\TemplateButtonType;
use App\Modules\Messaging\Enums\TemplateCategory;
use App\Modules\Messaging\Support\AuthenticationTemplate;
use App\Modules\Messaging\Support\TemplateButton;
use App\Modules\Messaging\Support\TemplateDefinition;
use App\Modules\Messaging\Support\TemplateRegistry;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

uses(TestCase::class);

mutates(TemplateRegistry::class);

it('registers the two invitation templates in es_MX with the category Meta gave them, and the variables of their text in order', function (string $key, TemplateCategory $category): void {
    $template = (new TemplateRegistry)->get($key);

    expect($template->key)->toBe($key)
        ->and($template->language)->toBe('es_MX')
        ->and($template->category)->toBe($category)
        ->and($template->bodyVariables())->toBe(['empresa', 'fecha_limite'])
        ->and($template->bodyParameterCount)->toBe(2)
        ->and($template->footer)->toBe('Humetria')
        ->and($template->isPending())->toBeFalse();
})->with([
    ['survey_invite_v1', TemplateCategory::Utility],
    ['engagement_invite_v1', TemplateCategory::Marketing],
]);

it('enables every registered template but the ones that wait for Meta, and nothing it does not register', function (): void {
    $registered = array_keys((new TemplateRegistry)->all());
    $enabled = config()->array('whatsapp.templates.enabled');

    expect(array_values(array_diff($registered, $enabled)))->toBe(['leave_statement_ready_v1', 'proof_code_v1'])
        ->and(array_values(array_diff($enabled, $registered)))->toBe([]);
});

it('keeps the approved texts of the catalog, word for word', function (): void {
    $registry = new TemplateRegistry;
    $survey = $registry->get('survey_invite_v1');
    $engagement = $registry->get('engagement_invite_v1');

    expect($survey->header)->toBe('Su evaluación de la NOM-035')
        ->and($survey->body)->toBe('Hola, buen día. Le escribimos de parte de {{empresa}}. Como parte de la NOM-035, tiene pendiente contestar una evaluación sobre su trabajo. Es confidencial y puede hacerlo hasta el {{fecha_limite}}. Su enlace es personal y solo sirve una vez.')
        ->and($engagement->header)->toBe('Encuesta anónima de clima')
        ->and($engagement->body)->toBe('Hola, buen día. Le escribimos de parte de {{empresa}}. Queremos saber cómo le va en su trabajo con esta encuesta anónima: nadie verá sus respuestas individuales. Tiene hasta el {{fecha_limite}} para contestarla y su enlace es personal.');
});

it('gives the invitations their three buttons: the link, the privacy notice and the opt-out', function (string $key, string $routeName): void {
    $buttons = (new TemplateRegistry)->get($key)->buttons;

    expect(array_map(fn ($button): string => $button->text, $buttons))->toBe(['Contestar ahora', 'Aviso de privacidad', 'Dejar de recibir'])
        ->and($buttons[0]->url)->toEndWith('{{1}}')
        ->and(str_replace('{{1}}', 'x', (string) $buttons[0]->url))->toBe(route($routeName, 'x'))
        ->and($buttons[1]->url)->toBe(route('privacy-notice'))
        ->and($buttons[2]->type)->toBe(TemplateButtonType::QuickReply);
})->with([
    ['survey_invite_v1', 'survey.show'],
    ['engagement_invite_v1', 'engagement.survey.show'],
    ['custom_survey_invite_anonymous_v1', 'surveys.respond.show'],
    ['custom_survey_invite_identified_v1', 'surveys.respond.show'],
]);

it('picks the template of a survey invitation by its mode, with the company and the last day as its variables', function (string $type, string $key): void {
    $template = (new TemplateRegistry)->forInvitation($type);

    expect($template->key)->toBe($key)
        ->and($template->bodyVariables())->toBe(['empresa', 'fecha_limite'])
        ->and($template->header)->toBeNull();
})->with([
    ['survey_invitation_anonymous', 'custom_survey_invite_anonymous_v1'],
    ['survey_invitation_identified', 'custom_survey_invite_identified_v1'],
]);

it('invites to the portal with the short code once worker_invite_v4 is on, and with v2 until Meta approves it', function (): void {
    $registry = new TemplateRegistry;
    config(['whatsapp.templates.enabled' => ['worker_invite_v2']]);
    expect($registry->forInvitation('worker_access_link')->key)->toBe('worker_invite_v2');

    config(['whatsapp.templates.enabled' => ['worker_invite_v2', 'worker_invite_v3', 'worker_invite_v4']]);
    $template = $registry->forInvitation('worker_access_link');

    expect($template->key)->toBe('worker_invite_v4')
        ->and($template->bodyVariables())->toBe(['empresa', 'codigo'])
        // Meta took naming the app as promotion (v3 rejected as INCORRECT_CATEGORY).
        ->and($template->body)->not->toContain('app')
        // Meta rejects a body that ends in a variable.
        ->and(str_ends_with($template->body, '}}.'))->toBeFalse();
});

it('throws for a template it does not know', function (): void {
    (new TemplateRegistry)->get('nope');
})->throws(InvalidArgumentException::class);

it('has a template for each invitation type the modules register', function (): void {
    $types = collect(app()->tagged(App\Modules\Messaging\Contracts\InvitationLinks::TAG))->map(fn (App\Modules\Messaging\Contracts\InvitationLinks $links): string => $links->type())->sort()->values()->all();
    $registry = new TemplateRegistry;

    // A notice of the portal or to a candidate has one template per notice: its reference always names it, so it has no template of its type.
    expect($types)->toBe(['campaign_participant', 'candidate_notice', 'engagement_invitation', 'survey_invitation_anonymous', 'survey_invitation_identified', 'worker_access_link', 'worker_portal_notice'])
        ->and(array_map(fn (string $type): string => $registry->forInvitation($type)->key, ['campaign_participant', 'engagement_invitation', 'survey_invitation_anonymous', 'survey_invitation_identified', 'worker_access_link']))->toBe(['survey_invite_v1', 'engagement_invite_v2', 'custom_survey_invite_anonymous_v1', 'custom_survey_invite_identified_v1', 'worker_invite_v2'])
        ->and(fn () => $registry->forInvitation('worker_portal_notice'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $registry->forInvitation('candidate_notice'))->toThrow(InvalidArgumentException::class);
});

it('builds worker_invite_v1 with the access button and the accented footer', function (): void {
    // As submitted to Meta on 2026-11-26: the button opens the short route of the one-use link.
    URL::forceRootUrl('https://humetria.com.mx');
    URL::forceScheme('https');
    $template = (new TemplateRegistry)->get('worker_invite_v1');

    expect($template)->toBeInstanceOf(TemplateDefinition::class)
        ->and($template->footer)->toBe('Humetría')
        ->and($template->bodyVariables())->toBe(['empresa'])
        ->and($template->isPending())->toBeFalse()
        ->and($template->buttons)->toHaveCount(1)
        ->and($template->buttons[0]->type)->toBe(TemplateButtonType::Url)
        ->and($template->buttons[0]->text)->toBe('Crear mi acceso')
        ->and($template->buttons[0]->url)->toBe('https://humetria.com.mx/access/{{1}}');
});

/**
 * The catalog of `2026-11-18-whatsapp-templates.md`, written out so a change to the registry is a change to this test too:
 * key => [header, body, button texts in order].
 */
function catalog(): array
{
    $hello = 'Hola, buen día. Le escribimos de parte de {{empresa}}.';
    $stop = 'Dejar de recibir';

    return [
        'survey_invite_v1' => ['Su evaluación de la NOM-035', "{$hello} Como parte de la NOM-035, tiene pendiente contestar una evaluación sobre su trabajo. Es confidencial y puede hacerlo hasta el {{fecha_limite}}. Su enlace es personal y solo sirve una vez.", ['Contestar ahora', 'Aviso de privacidad', $stop]],
        'seating_invite_v1' => ['Encuesta sobre su puesto de trabajo', "{$hello} Como parte de la Ley Silla, queremos saber cómo son los asientos y las pausas en su trabajo. Son unos minutos y puede contestar hasta el {{fecha_limite}}. Su enlace es personal y solo sirve una vez.", ['Contestar ahora', 'Aviso de privacidad', $stop]],
        'engagement_invite_v1' => ['Encuesta anónima de clima', "{$hello} Queremos saber cómo le va en su trabajo con esta encuesta anónima: nadie verá sus respuestas individuales. Tiene hasta el {{fecha_limite}} para contestarla y su enlace es personal.", ['Contestar ahora', 'Aviso de privacidad', $stop]],
        'survey_reminder_v1' => [null, 'Hola, buen día. Le recordamos que su evaluación de {{empresa}} sigue pendiente. Puede contestarla hasta el {{fecha_limite}}. Su enlace sigue siendo personal.', ['Continuar', $stop]],
        'engagement_reminder_v1' => [null, 'Hola, buen día. Le recordamos que su encuesta anónima de {{empresa}} sigue pendiente. Puede contestarla hasta el {{fecha_limite}}. Su enlace sigue siendo personal.', ['Continuar', $stop]],
        'leave_decision_v1' => [null, 'Hola, buen día. {{empresa}} ya respondió su solicitud del {{fecha}}. Puede verla en su portal.', ['Ver respuesta', $stop]],
        'leave_to_decide_v1' => [null, 'Hola, buen día. Tiene una solicitud de su equipo en {{empresa}} que le toca responder. Puede hacerlo en su portal.', ['Responder', $stop]],
        'policy_to_confirm_v1' => [null, 'Hola, buen día. {{empresa}} publicó su política de prevención y necesita que confirme que la leyó. Puede leerla y dar su acuse en su página.', ['Leer y confirmar', $stop]],
        'engagement_feedback_v1' => [null, 'Hola, buen día. {{empresa}} publicó lo que hará a partir de la encuesta de clima. Puede leerlo en su página.', ['Leer', $stop]],
        'seating_risks_v1' => [null, 'Hola, buen día. {{empresa}} ya evaluó su puesto de trabajo. Puede leer el resultado y confirmar que se lo explicaron en su página.', ['Ver resultado', $stop]],
        'seating_questions_v1' => [null, 'Hola, buen día. {{empresa}} quiere hacerle dos preguntas sobre su trabajo de pie. Contestar es voluntario y toma un minuto.', ['Contestar', $stop]],
        'telework_invite_v1' => [null, 'Hola, buen día. {{empresa}} le pide completar su lista de verificación de teletrabajo. Puede hacerlo en su portal.', ['Completar lista', $stop]],
        'telework_reminder_v1' => [null, 'Hola, buen día. Tiene pendientes en su portal de teletrabajo de {{empresa}}. Puede revisarlos cuando guste.', ['Ver pendientes', $stop]],
        'telework_answered_v1' => [null, 'Hola, buen día. {{empresa}} respondió el aviso que usted envió. El detalle solo se ve en su portal.', ['Ver respuesta']],
        'support_waiting_v1' => [null, 'Hola, buen día. {{empresa}} le dejó un aviso en su portal personal. Solo usted puede verlo.', ['Ver aviso']],
        'attendance_correction_v1' => [null, 'Hola, buen día. {{empresa}} respondió su solicitud de corrección de asistencia. Puede verla en su portal.', ['Ver respuesta', $stop]],
        'worker_invite_v1' => [null, 'Hola, buen día. {{empresa}} le invita a crear su acceso personal al portal. El enlace es personal y solo sirve una vez.', ['Crear mi acceso']],
        'access_link_v1' => [null, 'Hola, buen día. Este es el enlace que pidió para entrar a su portal de {{empresa}}. Solo sirve una vez y vence en {{minutos}} minutos.', ['Entrar al portal']],
        'key_registered_v1' => [null, 'Hola, buen día. Se registró una llave de acceso nueva en su portal de {{empresa}}. Si no fue usted, avísenos.', ['No fui yo']],
        'custom_survey_invite_anonymous_v1' => [null, "{$hello} Tiene una encuesta anónima pendiente: nadie verá sus respuestas individuales. Puede contestarla hasta el {{fecha_limite}} y su enlace es personal.", ['Contestar ahora', 'Aviso de privacidad', $stop]],
        'custom_survey_invite_identified_v1' => [null, "{$hello} Tiene una encuesta pendiente. Sus respuestas llevan su nombre. Puede contestarla hasta el {{fecha_limite}} y su enlace es personal.", ['Contestar ahora', 'Aviso de privacidad', $stop]],
        // Submitted on 2026-11-28 (`2026-11-28-whatsapp-plantillas-levantamiento.md`, A and C), as Meta holds them.
        'engagement_invite_v2' => [null, 'Hola, buen día. {{empresa}} le envió una encuesta anónima de clima laboral. Tiene hasta el {{fecha_limite}} para contestarla. Su enlace es personal y nadie verá sus respuestas individuales.', ['Contestar ahora', 'Aviso de privacidad', $stop]],
        'seating_invite_v2' => [null, 'Hola, buen día. {{empresa}} le envió la encuesta de Ley Silla sobre los asientos y las pausas de su puesto. Tiene hasta el {{fecha_limite}} para contestarla. Su enlace es personal y solo sirve una vez.', ['Contestar ahora', 'Aviso de privacidad', $stop]],
        'worker_invite_v2' => [null, 'Hola, buen día. {{empresa}} dio de alta su acceso al portal de personal. Para activarlo, abra su enlace personal; solo sirve una vez.', ['Activar mi acceso']],
        // With the short code for whoever uses the app (Victor, 2026-12-08); goes out once Meta approves it, v2 until then.
        'worker_invite_v3' => [null, 'Hola, buen día. {{empresa}} dio de alta su acceso al portal de personal. Para activarlo, abra su enlace personal o, si usa la app de Humetría, escriba el código {{codigo}}. Sirve una sola vez.', ['Activar mi acceso']],
        'worker_invite_v4' => [null, 'Hola, buen día. {{empresa}} dio de alta su acceso al portal de personal. Para activarlo, abra su enlace personal o escriba el código {{codigo}} donde se lo pidan. Sirve una sola vez.', ['Activar mi acceso']],
        'trauma_invite_v1' => [null, 'Hola, buen día. {{empresa}} le pide contestar un cuestionario confidencial sobre su trabajo. Puede hacerlo hasta el {{fecha_limite}}. Su enlace es personal y solo sirve una vez.', ['Contestar ahora', 'Aviso de privacidad', $stop]],
        'attendance_mark_corrected_v1' => [null, 'Hola, buen día. {{empresa}} corrigió una marca de su asistencia del {{fecha}}. Puede revisarla en su portal.', ['Ver mi semana', $stop]],
        'attendance_dispute_answered_v1' => [null, 'Hola, buen día. {{empresa}} respondió la objeción que hizo a su semana de asistencia. Puede verla en su portal.', ['Ver respuesta']],
        'attendance_missing_exit_v1' => [null, 'Hola, buen día. No quedó registrada su salida del {{fecha}} en {{empresa}}. Si salió, puede pedir la corrección en su portal.', ['Pedir corrección', $stop]],
        'attendance_week_to_confirm_v1' => [null, 'Hola, buen día. Su semana de asistencia en {{empresa}} está lista para que la confirme. Puede revisarla en su portal.', ['Confirmar semana', $stop]],
        'leave_days_granted_v1' => [null, 'Hola, buen día. Ya tiene {{dias}} días de vacaciones disponibles en {{empresa}}. Puede consultarlos y pedirlos en su portal.', ['Ver mis vacaciones', $stop]],
        'leave_days_expiring_v1' => [null, 'Hola, buen día. Tiene {{dias}} días de vacaciones en {{empresa}} que vencen el {{fecha}}. Puede pedirlos en su portal.', ['Ver mis vacaciones', $stop]],
        // Reglas de horas extra, submitted to Meta on 2026-12-05.
        'attendance_overtime_v1' => [null, 'Hola, buen día. {{empresa}} revisó horas extra de su registro de asistencia. Puede ver la respuesta en su portal.', ['Ver mi semana', $stop]],
        'leave_statement_ready_v1' => [null, 'Hola, buen día. Su constancia de vacaciones en {{empresa}} está lista. Puede revisarla y confirmar de recibida en su portal.', ['Ver mi constancia', $stop]],
        // Submitted on 2026-11-28 (`2026-11-28-whatsapp-plantillas-levantamiento.md`, D, E and F), as Meta holds them.
        'custom_survey_reminder_anonymous_v1' => [null, 'Hola, buen día. Le recordamos que su encuesta anónima de {{empresa}} sigue pendiente. Puede contestarla hasta el {{fecha_limite}}. Su enlace sigue siendo personal.', ['Continuar', $stop]],
        'custom_survey_reminder_identified_v1' => [null, 'Hola, buen día. Le recordamos que su encuesta de {{empresa}} sigue pendiente. Sus respuestas llevan su nombre. Puede contestarla hasta el {{fecha_limite}}. Su enlace sigue siendo personal.', ['Continuar', $stop]],
        'custom_survey_extended_v1' => [null, 'Hola, buen día. {{empresa}} amplió el plazo de su encuesta pendiente. Ahora puede contestarla hasta el {{fecha_limite}} con el mismo enlace personal.', ['Contestar', $stop]],
        'expense_to_approve_v1' => [null, 'Hola, buen día. Tiene una solicitud de gastos de su equipo en {{empresa}} por {{monto}} que le toca responder. Puede hacerlo en su portal.', ['Responder', $stop]],
        'expense_rejected_v1' => [null, 'Hola, buen día. {{empresa}} rechazó su solicitud de gastos por {{monto}}. El motivo está en su portal.', ['Ver solicitud', $stop]],
        'expense_advance_released_v1' => [null, 'Hola, buen día. {{empresa}} liberó su anticipo de {{monto}}. Guarde sus comprobantes; tiene hasta el {{fecha}} para comprobarlo.', ['Ver mi anticipo', $stop]],
        'expense_proof_due_v1' => [null, 'Hola, buen día. Su anticipo de {{monto}} en {{empresa}} debe comprobarse a más tardar el {{fecha}}. Puede subir sus comprobantes en su portal.', ['Subir comprobantes', $stop]],
        'expense_proof_overdue_v1' => [null, 'Hola, buen día. Venció el plazo para comprobar su anticipo de {{monto}} en {{empresa}}. Si tiene sus comprobantes, súbalos cuanto antes en su portal.', ['Ver mi anticipo']],
        'expense_receipt_rejected_v1' => [null, 'Hola, buen día. {{empresa}} rechazó un comprobante de su solicitud de gastos. Puede reemplazarlo o quitarlo en su portal; su solicitud sigue abierta.', ['Ver comprobante', $stop]],
        'expense_approved_v1' => [null, 'Hola, buen día. {{empresa}} aprobó {{monto}} de su reembolso. Le avisaremos cuando quede pagado.', ['Ver solicitud', $stop]],
        'expense_paid_v1' => [null, 'Hola, buen día. {{empresa}} registró el pago de su reembolso por {{monto}}. Puede ver el detalle en su portal.', ['Ver solicitud', $stop]],
        'expense_return_due_v1' => [null, 'Hola, buen día. Tiene que devolver {{monto}} de su anticipo en {{empresa}}. Los detalles están en su portal.', ['Ver mi anticipo']],
        'expense_settled_v1' => [null, 'Hola, buen día. Su anticipo de {{monto}} en {{empresa}} quedó liquidado por {{forma}}. Puede ver el detalle en su portal.', ['Ver mi anticipo', $stop]],
        'application_update_v1' => [null, 'Hola, buen día. Hay novedades sobre su postulación a {{vacante}} en {{empresa}}. Puede consultarlas con su enlace.', ['Ver mi postulación', $stop]],
        'interview_scheduled_v1' => [null, 'Hola, buen día. {{empresa}} le invita a una entrevista para {{vacante}} el {{fecha}} a las {{hora}}. Los detalles y la invitación para su calendario están en su correo y en su enlace.', ['Ver detalles', $stop]],
        'interview_rescheduled_v1' => [null, 'Hola, buen día. Cambió la fecha de su entrevista para {{vacante}} en {{empresa}}: ahora es el {{fecha}} a las {{hora}}. Los detalles están en su enlace.', ['Ver detalles', $stop]],
        'interview_cancelled_v1' => [null, 'Hola, buen día. {{empresa}} canceló su entrevista para {{vacante}} del {{fecha}}. Le avisaremos si hay una nueva fecha.', ['Ver detalles', $stop]],
        'interview_reminder_v1' => [null, 'Hola, buen día. Le recordamos su entrevista para {{vacante}} en {{empresa}} mañana a las {{hora}}. Los detalles están en su enlace.', ['Ver detalles', $stop]],
        'offer_sent_v1' => [null, 'Hola, buen día. {{empresa}} le envió una propuesta para {{vacante}}. Puede responderla antes del {{fecha}} desde su enlace personal.', ['Ver propuesta', $stop]],
        'offer_expiring_v1' => [null, 'Hola, buen día. Su propuesta para {{vacante}} en {{empresa}} vence el {{fecha}}. Puede responderla con su enlace.', ['Ver propuesta', $stop]],
        'onboarding_documents_v1' => [null, 'Hola, buen día. Para completar su ingreso a {{empresa}}, suba sus documentos en su portal.', ['Subir documentos', $stop]],
        'onboarding_documents_reminder_v1' => [null, 'Hola, buen día. Le faltan {{cuantos}} documentos para completar su ingreso a {{empresa}}. Puede subirlos en su portal.', ['Subir documentos', $stop]],
        'onboarding_document_rejected_v1' => [null, 'Hola, buen día. {{empresa}} necesita otra versión de uno de sus documentos de ingreso. El motivo está en su portal.', ['Ver documento', $stop]],
        'contract_to_acknowledge_v1' => [null, 'Hola, buen día. {{empresa}} le pide leer su contrato y firmar el acuse en su portal.', ['Leer contrato']],
        'first_day_reminder_v1' => [null, 'Hola, buen día. Le recordamos que su primer día en {{empresa}} es el {{fecha}}. Si tiene dudas, consulte su portal.', ['Ver mi portal', $stop]],
        // Submitted on 2026-12-02 for the demo conversations (§7 of `2026-12-02-whatsapp-inbox-design.md`); not enabled until Meta approves.
        'demo_followup_v1' => [null, 'Hola {{nombre}}, recibimos tu solicitud de demo de Humetría para {{empresa}}. ¿Cuándo te gustaría agendarla? Elige una opción o escríbenos aquí.', ['Elegir horario', 'Prefiero una llamada', $stop]],
        'demo_resume_v1' => [null, 'Hola {{nombre}}, queremos retomar tu solicitud de demo de Humetría para {{empresa}}. ¿Todavía te interesa agendarla?', ['Elegir horario', $stop]],
        'team_new_message_v1' => [null, 'Tienes un mensaje nuevo de {{empresa}} en la consola de Humetría. Entra para contestarlo.', []],
    ];
}

/** The templates submitted before the accented footer (2026-11-26): they keep the one Meta approved. */
function unaccented(): array
{
    return ['survey_invite_v1', 'seating_invite_v1', 'engagement_invite_v1', 'survey_reminder_v1', 'engagement_reminder_v1'];
}

/**
 * The templates Meta took as MARKETING: the seven that are sent (decision 3 of the design) and the three invitations v1 that v2
 * replaced (Meta, 2026-12-01), plus demo_resume_v1, submitted as MARKETING on 2026-12-02, and team_new_message_v1, submitted
 * as UTILITY and taken as MARKETING (checked 2026-12-03). The rest stay UTILITY.
 */
function marketing(): array
{
    return ['trauma_invite_v1', 'leave_days_granted_v1', 'support_waiting_v1', 'telework_reminder_v1', 'telework_invite_v1', 'seating_questions_v1', 'engagement_feedback_v1',
        'seating_invite_v1', 'engagement_invite_v1', 'worker_invite_v1', 'demo_resume_v1', 'team_new_message_v1'];
}

/** The notices whose button opens the short address of a page of the portal (`/m/{code}`). */
function portalNotices(): array
{
    return [
        'leave_decision_v1', 'leave_to_decide_v1', 'policy_to_confirm_v1', 'engagement_feedback_v1', 'seating_risks_v1', 'seating_questions_v1',
        'telework_invite_v1', 'telework_reminder_v1', 'telework_answered_v1', 'support_waiting_v1', 'attendance_correction_v1', 'access_link_v1',
        'key_registered_v1', 'attendance_mark_corrected_v1', 'attendance_dispute_answered_v1', 'attendance_missing_exit_v1',
        'expense_to_approve_v1', 'expense_rejected_v1', 'expense_advance_released_v1', 'expense_proof_due_v1', 'expense_proof_overdue_v1',
        'expense_receipt_rejected_v1', 'expense_approved_v1', 'expense_paid_v1', 'expense_return_due_v1', 'expense_settled_v1',
        'onboarding_documents_v1', 'onboarding_documents_reminder_v1', 'onboarding_document_rejected_v1', 'contract_to_acknowledge_v1',
        'first_day_reminder_v1', 'application_update_v1', 'interview_scheduled_v1', 'interview_rescheduled_v1', 'interview_cancelled_v1',
        'interview_reminder_v1', 'offer_sent_v1', 'offer_expiring_v1',
    ];
}

it('registers every template of the catalog, and nothing else', function (): void {
    expect(array_keys((new TemplateRegistry)->all()))->toEqualCanonicalizing([...array_keys(catalog()), 'proof_code_v1'])
        ->and(count((new TemplateRegistry)->all()))->toBe(64);
});

it('writes each text of the catalog word for word, with its footer and its buttons', function (string $key): void {
    [$header, $body, $buttons] = catalog()[$key];
    $template = (new TemplateRegistry)->get($key);

    expect($template)->toBeInstanceOf(TemplateDefinition::class)
        ->and($template->header)->toBe($header)
        ->and($template->body)->toBe($body)
        ->and($template->footer)->toBe(in_array($key, unaccented(), true) ? 'Humetria' : 'Humetría')
        ->and($template->language)->toBe('es_MX')
        ->and($template->category)->toBe(in_array($key, marketing(), true) ? TemplateCategory::Marketing : TemplateCategory::Utility)
        ->and(array_map(fn (TemplateButton $button): string => $button->text, $template->buttons))->toBe($buttons);
})->with(array_keys(catalog()));

it('gives the examples of the catalog to every variable', function (): void {
    // Meta was shown another amount for the return of an advance: that template keeps its own.
    $own = ['expense_return_due_v1' => ['monto' => '$350.00'], 'worker_invite_v3' => ['codigo' => 'K7Q4-MP2X'], 'worker_invite_v4' => ['codigo' => 'K7Q4-MP2X']];

    foreach ((new TemplateRegistry)->all() as $template) {
        if ($template instanceof TemplateDefinition) {
            expect($template->examples)->each->not->toBeEmpty();
            expect(array_diff_assoc($template->examples, [...['empresa' => 'Industrias Ejemplo', 'fecha_limite' => 'viernes 20 de noviembre', 'fecha' => 'lunes 16 de noviembre', 'minutos' => '15', 'dias' => '14', 'monto' => '$2,500.00', 'forma' => 'descuento por nómina', 'cuantos' => '3', 'vacante' => 'Operador de montacargas', 'hora' => '10:30', 'nombre' => 'Laura'], ...$own[$template->key] ?? []]))->toBe([], $template->key);
        }
    }
});

it('gives the examples Meta was shown', function (string $key, array $examples): void {
    expect((new TemplateRegistry)->get($key)->examples)->toBe($examples);
})->with([
    'monto' => ['expense_paid_v1', ['empresa' => 'Industrias Ejemplo', 'monto' => '$2,500.00']],
    'monto of a return' => ['expense_return_due_v1', ['empresa' => 'Industrias Ejemplo', 'monto' => '$350.00']],
    'forma' => ['expense_settled_v1', ['empresa' => 'Industrias Ejemplo', 'monto' => '$2,500.00', 'forma' => 'descuento por nómina']],
    'cuantos' => ['onboarding_documents_reminder_v1', ['empresa' => 'Industrias Ejemplo', 'cuantos' => '3']],
    'codigo of v4' => ['worker_invite_v4', ['empresa' => 'Industrias Ejemplo', 'codigo' => 'K7Q4-MP2X']],
    'codigo' => ['worker_invite_v3', ['empresa' => 'Industrias Ejemplo', 'codigo' => 'K7Q4-MP2X']],
    'vacante and hora' => ['interview_scheduled_v1', ['empresa' => 'Industrias Ejemplo', 'fecha' => 'lunes 16 de noviembre', 'vacante' => 'Operador de montacargas', 'hora' => '10:30']],
]);

it('has the opt-out in every template that is not a code, a security notice or a mandatory notice', function (): void {
    $without = ['telework_answered_v1', 'support_waiting_v1', 'worker_invite_v1', 'worker_invite_v2', 'worker_invite_v3', 'worker_invite_v4', 'access_link_v1', 'key_registered_v1', 'attendance_dispute_answered_v1', 'expense_proof_overdue_v1', 'expense_return_due_v1', 'contract_to_acknowledge_v1', 'team_new_message_v1'];

    foreach (catalog() as $key => [, , $buttons]) {
        expect(in_array('Dejar de recibir', $buttons, true))->toBe(! in_array($key, $without, true));
    }
});

it('points every notice of the portal at its short address, and nothing is pending any more', function (): void {
    URL::forceRootUrl('https://humetria.com.mx');
    URL::forceScheme('https');
    $registry = new TemplateRegistry;

    foreach (catalog() as $key => $_) {
        expect($registry->get($key)->isPending())->toBeFalse($key);
    }

    foreach (portalNotices() as $key) {
        $button = $registry->get($key)->buttons[0];
        expect($button->url)->toBe('https://humetria.com.mx/m/{{1}}', $key)
            ->and($button->example)->toBe('a1b2c3', $key);
    }

    $survey = fn (string $key): ?string => $registry->get($key)->buttons[0]->url;
    expect($survey('survey_reminder_v1'))->toBe('https://humetria.com.mx/survey/{{1}}')
        ->and($survey('engagement_reminder_v1'))->toBe('https://humetria.com.mx/engagement/{{1}}')
        ->and($survey('seating_invite_v1'))->toBe('https://humetria.com.mx/survey/{{1}}')
        ->and($survey('seating_invite_v2'))->toBe('https://humetria.com.mx/survey/{{1}}')
        ->and($survey('trauma_invite_v1'))->toBe('https://humetria.com.mx/survey/{{1}}')
        ->and($survey('engagement_invite_v2'))->toBe('https://humetria.com.mx/engagement/{{1}}')
        ->and($survey('worker_invite_v2'))->toBe('https://humetria.com.mx/access/{{1}}')
        ->and($survey('custom_survey_reminder_anonymous_v1'))->toBe('https://humetria.com.mx/s/r/{{1}}')
        ->and($survey('custom_survey_reminder_identified_v1'))->toBe('https://humetria.com.mx/s/r/{{1}}')
        ->and($survey('custom_survey_extended_v1'))->toBe('https://humetria.com.mx/s/r/{{1}}')
        ->and($registry->get('seating_invite_v2')->buttons[1]->url)->toBe('https://humetria.com.mx/privacy-notice');
});

it('names the variables of the new notices in the order of their text', function (string $key, array $variables): void {
    expect((new TemplateRegistry)->get($key)->bodyVariables())->toBe($variables);
})->with([
    ['leave_days_granted_v1', ['dias', 'empresa']],
    ['leave_days_expiring_v1', ['dias', 'empresa', 'fecha']],
    ['leave_statement_ready_v1', ['empresa']],
    ['attendance_missing_exit_v1', ['fecha', 'empresa']],
    ['attendance_mark_corrected_v1', ['empresa', 'fecha']],
    ['attendance_week_to_confirm_v1', ['empresa']],
    ['attendance_overtime_v1', ['empresa']],
    ['trauma_invite_v1', ['empresa', 'fecha_limite']],
    ['seating_invite_v2', ['empresa', 'fecha_limite']],
]);

it('models the proof code as the authentication template of Meta: fixed text, a copy-code button, nothing of ours', function (): void {
    $template = (new TemplateRegistry)->get('proof_code_v1');

    expect($template)->toBeInstanceOf(AuthenticationTemplate::class)
        ->and($template->category)->toBe(TemplateCategory::Authentication)
        ->and($template->language)->toBe('es_MX')
        ->and($template->button()->type)->toBe(TemplateButtonType::CopyCode)
        ->and($template->button()->text)->toBe('Copiar código');
});

it('feeds the invitation templates the variables the modules fill, in the order they fill them', function (): void {
    $registry = new TemplateRegistry;

    // Campaigns, Engagement and Surveys pass [company trade name, last day], WorkerAccess [company trade name]; the definition names them by order.
    $filled = ['campaign_participant' => ['empresa', 'fecha_limite'], 'engagement_invitation' => ['empresa', 'fecha_limite'], 'survey_invitation_anonymous' => ['empresa', 'fecha_limite'], 'survey_invitation_identified' => ['empresa', 'fecha_limite'], 'worker_access_link' => ['empresa']];

    foreach (collect(app()->tagged(App\Modules\Messaging\Contracts\InvitationLinks::TAG))->filter(fn ($links): bool => isset($filled[$links->type()])) as $links) {
        expect($registry->forInvitation($links->type())->bodyVariables())->toBe($filled[$links->type()]);
    }
});

it('asks for the seating invite only by its name: it has no invitation type yet', function (): void {
    expect((new TemplateRegistry)->get('seating_invite_v1')->bodyVariables())->toBe(['empresa', 'fecha_limite']);
    (new TemplateRegistry)->forInvitation('seating_participant');
})->throws(InvalidArgumentException::class);

it('never starts or ends a body with a variable, which Meta rejects (confirmed against the real API)', function (): void {
    foreach (catalog() as $key => [, $body]) {
        expect($body)->not->toMatch('/\A\W*\{\{/', $key)->not->toMatch('/\{\{\w+\}\}\W*\z/', $key);
    }
});

it('has no phone button in any template: «Llamar a RH» was dropped', function (): void {
    foreach ((new TemplateRegistry)->all() as $template) {
        if ($template instanceof TemplateDefinition) {
            expect(array_map(fn (TemplateButton $button): TemplateButtonType => $button->type, $template->buttons))->not->toContain(TemplateButtonType::Phone);
        }
    }
});

it('points every button URL at https, with the variable only at the end, as Meta asks', function (): void {
    URL::forceRootUrl('https://humetria.test');
    URL::forceHttps();

    foreach ((new TemplateRegistry)->all() as $template) {
        foreach ($template instanceof TemplateDefinition ? $template->buttons : [] as $button) {
            if ($button->url !== null) {
                expect($button->url)->toStartWith('https://')
                    ->and(substr_count($button->url, '{{'))->toBe($button->variable ? 1 : 0)
                    ->and(str_ends_with($button->url, '{{1}}'))->toBe($button->variable);
            }
        }
    }
});

it('marks the templates Meta took as MARKETING, and the rest as UTILITY but the proof code', function (): void {
    $categories = array_map(fn (TemplateDefinition|AuthenticationTemplate $template): TemplateCategory => $template->category, (new TemplateRegistry)->all());

    expect(array_keys(array_filter($categories, fn (TemplateCategory $category): bool => $category === TemplateCategory::Marketing)))->toEqualCanonicalizing(marketing())
        ->and(array_keys(array_filter($categories, fn (TemplateCategory $category): bool => $category === TemplateCategory::Authentication)))->toBe(['proof_code_v1'])
        ->and(count(array_filter($categories, fn (TemplateCategory $category): bool => $category === TemplateCategory::Utility)))->toBe(count($categories) - 13);
});

it('names the category of a template by its key, UTILITY when there is no key or it is unknown', function (?string $key, TemplateCategory $category): void {
    expect((new TemplateRegistry)->categoryOf($key))->toBe($category);
})->with([
    'marketing' => ['telework_invite_v1', TemplateCategory::Marketing],
    'utility' => ['survey_invite_v1', TemplateCategory::Utility],
    'authentication' => ['proof_code_v1', TemplateCategory::Authentication],
    'no key' => [null, TemplateCategory::Utility],
    'unknown' => ['nope_v9', TemplateCategory::Utility],
]);

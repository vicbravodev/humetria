<?php

declare(strict_types=1);

use App\Http\Analytics;
use App\Modules\Demos\Actions\ForgetAdClicks;
use App\Modules\Demos\Http\Middleware\RememberDemoAttribution;

/*
 * The privacy notice (resources/js/components/landing/privacy-notice-content.ts) says which cookies exist, what they are
 * called and how long they last. Those facts live in the code: the notice is pinned to them, so changing one without the
 * other fails here instead of leaving the notice saying something untrue.
 */
function privacyNoticeText(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/landing/privacy-notice-content.ts');
}

it('names the session cookie the app really sets', function (): void {
    expect(privacyNoticeText())->toContain(config()->string('session.cookie'))
        ->toContain('XSRF-TOKEN');
});

it('names the attribution cookie and its 90 days', function (): void {
    expect(privacyNoticeText())->toContain(RememberDemoAttribution::COOKIE)->toContain('90 días');
});

it('says PostHog measures the landing only, what it counts and that errors are reported, not that the visitor consents', function (): void {
    $text = privacyNoticeText();

    expect($text)->toContain('Medimos las visitas de la página de inicio, de la página de cada herramienta y de la guía de jornada')->toContain('PostHog')
        ->and($text)->toContain('qué botones y enlaces')->toContain('hasta dónde bajas')->toContain('errores técnicos')
        ->and($text)->not->toContain('Hoy no medimos')->not->toContain('no registramos tus clics')
        ->and($text)->not->toContain('Google Analytics')->not->toContain('_ga')
        ->and($text)->not->toContain('con tu consentimiento');
});

it('names the one PostHog host the code talks to, and says it sets no cookie and keeps no IP', function (): void {
    $text = privacyNoticeText();
    $options = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/lib/analytics.ts');

    expect($text)->toContain(parse_url(Analytics::HOST, PHP_URL_HOST))
        ->and($text)->toContain('PostHog no escribe cookies')->toContain('No guardamos tu dirección IP')
        ->and($options)->toContain("persistence: 'localStorage'")->toContain('ip: false')
        ->and($options)->toContain('disable_session_recording: true')->toContain('autocapture: false');
});

it('says Humi conversations go to PostHog in the United States, and the anonymous comments never do', function (): void {
    $text = privacyNoticeText();
    $listener = (string) file_get_contents(dirname(__DIR__, 2).'/app/Modules/Assistant/Listeners/SendLlmAnalytics.php');

    expect($text)->toContain('Humi')->toContain('lo que le escribes y lo que te responde')->toContain('Estados Unidos')
        ->toContain('para mejorar el asistente')->toContain('nunca el texto de los comentarios')
        ->toContain('registros técnicos de nuestro servidor')
        ->and($listener)->toContain('$prompt->agent instanceof HumiAssistant')->toContain("'\$ai_input'");
});

it('says browser errors of the rest of the platform go to PostHog without the page address, and keeps nothing in the browser', function (): void {
    $text = privacyNoticeText();
    $options = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/lib/error-tracking.ts');

    expect($text)->toContain('no medimos visitas')->not->toContain('el panel no lo cargan')
        ->toContain('si algo falla en tu navegador')->toContain('nunca la dirección de la página')
        ->toContain('no guarda nada en tu navegador')
        ->and($options)->toContain("persistence: 'memory'")->toContain("person_profiles: 'never'")->toContain('ip: false');
});

it('says the ad click id goes to Google Ads without who asked, only with measurement, and is erased at 90 days', function (): void {
    $text = privacyNoticeText();

    expect($text)->toContain('identificador del clic')->toContain('Google Ads')
        ->toContain('sin tu nombre, correo, teléfono ni empresa')
        ->toContain('a los '.ForgetAdClicks::DAYS.' días de tu solicitud')
        ->not->toContain('No guardamos identificadores de clic')
        // In plain words, as the other notices say it: the names of Google's parameters tell a reader nothing.
        ->not->toContain('gclid')->not->toContain('gbraid')->not->toContain('wbraid');
});

it('says the theme preference lasts a year, as the appearance hook writes it', function (): void {
    expect(privacyNoticeText())->toContain('en el almacenamiento local de tu navegador')
        ->and((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/hooks/use-appearance.tsx'))->toContain('days = 365');
});

it('names Meta and Resend as who delivers the messages, what each receives, the transfer to the United States and the STOP', function (): void {
    $text = privacyNoticeText();

    expect($text)->toContain('Mensajes por WhatsApp y por correo')
        ->toContain('Meta')->toContain('WhatsApp')->toContain('Resend')
        ->toContain('tu número de celular')->toContain('la plantilla del mensaje')
        ->toContain('tu correo')->toContain('Estados Unidos')
        ->toContain('STOP')
        ->toContain('nunca se ligan con el canal')
        // Written down, with its words, so the notice and the code that sends say the same thing.
        ->toContain('nunca publicidad');
});

it('says the demo conversations by WhatsApp are kept, who sees them, that they go when the retention says and the STOP', function (): void {
    $months = config()->integer('conversations.retention_months');

    expect(privacyNoticeText())->toContain('Si pides una demo, podemos escribirte por WhatsApp desde el número de Humetría. Guardamos esa conversación, con tu número y los archivos que nos mandes, para atenderte; la ven solo las personas del equipo de Humetría encargadas de las demos. La borramos '.$months.' meses después del último mensaje. Responde STOP para que dejemos de escribirte.')
        // What a company sends keeps only its status: the conversations of the demos do keep what is said.
        ->toContain('De cada mensaje que manda una empresa guardamos')->not->toContain('De cada mensaje guardamos');
});

it('only has WhatsApp templates that are UTILITY, plus the authentication code, which is what the notice promises: never advertising', function (): void {
    // Meta bills these twelve as MARKETING; what they say is never advertising, so the notice keeps its promise (Victor, 2026-12-01).
    // team_new_message_v1 tells Humetria's own team that someone wrote back; Meta took it as MARKETING (Victor, 2026-12-03).
    // demo_resume_v1 is Humetria's own follow-up to someone who asked for a demo, not a company notice; it was submitted as
    // MARKETING on purpose (design of the demo conversations, §7, approved by Victor on 2026-12-02).
    // Only this list may differ: a new template that is not UTILITY still fails here until someone decides it on purpose.
    $takenAsMarketing = [
        'engagement_feedback_v1', 'engagement_invite_v1', 'leave_days_granted_v1', 'seating_invite_v1', 'seating_questions_v1',
        'support_waiting_v1', 'telework_invite_v1', 'telework_reminder_v1', 'trauma_invite_v1', 'worker_invite_v1',
        'demo_resume_v1', 'team_new_message_v1',
    ];
    $categories = array_map(fn ($template): string => $template->category->value, (new App\Modules\Messaging\Support\TemplateRegistry)->all());
    $notUtility = array_keys(array_filter($categories, fn (string $category): bool => $category !== 'UTILITY'));

    expect($categories)->not->toBe([])
        ->and(array_values(array_unique(array_diff_key($categories, array_flip($takenAsMarketing)))))->toEqualCanonicalizing(['UTILITY', 'AUTHENTICATION'])
        ->and($notUtility)->toEqualCanonicalizing([...$takenAsMarketing, 'proof_code_v1']);
});

it('keeps the legal items marked as pending review', function (): void {
    expect(substr_count(privacyNoticeText(), 'pendiente de revisión legal'))->toBe(1)
        ->and(privacyNoticeText())->toContain('${REVIEW}');
});

it('says the panel of a company may be recorded, anonymous and masked, and what is never recorded', function (): void {
    $text = privacyNoticeText();
    $recording = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/lib/session-recording.ts')
        .file_get_contents(dirname(__DIR__, 2).'/resources/js/lib/recording-mask.ts');

    expect($text)->toContain('grabación anónima de la pantalla')->toContain('los nombres, los correos, las cifras y todo dato de tu empresa, y lo que escribes, aparecen ocultos')
        ->toContain('el buzón de quejas, la Guía I, Humi ni tu cuenta personal')->toContain('mientras alguien de soporte entra como tú')
        ->and($recording)->toContain("maskTextSelector: '*'")->toContain('maskTextFn: maskText')->toContain('rememberData(page)')->toContain('maskAllInputs: true')->toContain("person_profiles: 'never'")
        ->toContain("'complaints/'")->toContain("'campaigns/trauma'")->toContain("'results/screenings'")->toContain("'assistant/'")->toContain("'settings/'")
        ->toContain("prop(props, 'impersonator') == null");
});

it('says a visit to the landing may be recorded, anonymous and with what is typed hidden, and that how fast it loads is measured', function (): void {
    $text = privacyNoticeText();
    $options = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/lib/analytics.ts');

    expect($text)->toContain('puede guardar una grabación anónima de tu visita')
        ->toContain('Lo que escribes en el formulario aparece oculto')
        ->toContain('cuánto tarda en cargar la página')
        ->not->toContain('No grabamos tu sesión')
        ->and($options)->toContain('maskAllInputs: true')->toContain('web_vitals: true')->toContain('network_timing: false')
        ->toContain('recordHeaders: false')->toContain('recordBody: false')->toContain("person_profiles: 'never'");
});

it('says what the workers\' app keeps on the phone and what a push says', function (): void {
    $text = privacyNoticeText();
    $root = dirname(__DIR__, 2);
    $worker = (string) file_get_contents($root.'/resources/js/lib/pwa/sw-rules.ts');
    $store = (string) file_get_contents($root.'/resources/js/hooks/use-offline-store.ts');

    expect($text)->toContain('La app de las personas trabajadoras')
        ->toContain('Registro de jornada')->and($worker)->toContain("title: 'Registro de jornada'")
        ->and($text)->toContain('Tiene un aviso nuevo')->and($worker)->toContain("title: 'Tiene un aviso nuevo'")
        ->and($text)->not->toContain('aviso en Humetría')
        ->toContain('Recursos Humanos revisó una de sus marcas')->and($worker)->toContain('Recursos Humanos revisó una de sus marcas')
        ->toContain('Respondieron su solicitud de corrección')->and($worker)->toContain('Respondieron su solicitud de corrección')
        ->and($text)->toContain('Recursos Humanos revisó sus horas extra')->and($worker)->toContain('Recursos Humanos revisó sus horas extra')
        ->and($text)->toContain('Tiene una encuesta pendiente')->and($worker)->toContain('Tiene una encuesta pendiente')
        ->and($text)->toContain('con el título «Encuestas»')->and($worker)->toContain("title: 'Encuestas'")
        ->and($text)->not->toContain('de cuál de dos tipos')
        ->and($text)->toContain('almacenamiento del navegador del teléfono')->and($store)->toContain('indexedDB.open(')
        ->and($text)->toContain('nunca en segundo plano')
        ->and($text)->toContain('cifrado')
        // A push says which kind it is and nothing else: notify() takes the person and the kind, no free text.
        ->and((new ReflectionMethod(App\Modules\Notifications\Support\PushNotifier::class, 'notify'))->getParameters()[1]->getType()?->getName())->toBe(App\Modules\Notifications\Enums\PushKind::class);
});

// Google Play asks the privacy policy of the installed app to say what it takes from the phone, the location used with the
// app closed included, and how to remove the phone and ask the data be deleted.
it('says what the installed app takes from the phone, that the reminder\'s location never leaves it, and how to remove it', function (): void {
    $text = privacyNoticeText();

    expect($text)->toContain('La app Humetría para Android y iPhone')
        ->toContain('Humetría nunca recibe su huella ni su rostro.')
        ->toContain('usa su ubicación aunque la app esté cerrada o no la esté usando, solo para avisarle cuando llega a su centro de trabajo')
        ->toContain('Esa ubicación no sale del teléfono')
        ->toContain('La app no muestra publicidad')
        ->toContain('Pasan por el servicio de avisos de Apple (iPhone) o de Google (Android), que recibe un identificador del teléfono y el texto fijo del aviso, nunca el nombre de la persona')
        ->and(App\Modules\Notifications\Enums\PushKind::MarkReviewed->title())->toBe('Registro de jornada')
        ->and(App\Modules\Notifications\Enums\PushKind::SurveyPending->title())->toBe('Encuestas')
        ->and(Route::has('notifications.app.push.destroy'))->toBeTrue()
        ->and($text)
        ->toContain('«Quitar este teléfono», en Cuenta, borra del teléfono la llave y la sesión y las da de baja en Humetría.')
        ->and(Route::has('worker.api.device.destroy'))->toBeTrue();
});

it('says the Google tag measures the ads on the measured pages, where it connects, what Google gets and how to refuse it', function (): void {
    $text = privacyNoticeText();
    $tag = (string) file_get_contents(dirname(__DIR__, 2).'/app/Http/GoogleTag.php');

    expect($text)->toContain('etiqueta de Google')->toContain('googletagmanager.com')->toContain('doubleclick.net')
        ->toContain('sin tu nombre, correo, teléfono, empresa ni mensaje')->toContain('_gcl_au')
        ->toContain('myadcenter.google.com')->toContain('Medir nuestros anuncios no es necesario')
        ->not->toContain('necesarias y sin fines publicitarios')
        ->and($tag)->toContain('Analytics::measuredRoutes()')->toContain('Consent::analyticsAllowed');
});

<?php

declare(strict_types=1);

use App\Modules\WorkerAccess\Http\Middleware\RequireAppSession;
use App\Modules\WorkerAccess\Http\Middleware\RequireWorkerSession;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * The public surface of the app: routes that may be reached without authentication.
 * Adding a name here needs a one-line reason.
 *
 * @return list<string>
 */
function publicRouteNames(): array
{
    return [
        'home', // landing page
        'privacy-notice', // guest: el aviso de privacidad del sitio; texto fijo, sin datos de nadie
        'roadmap', // guest: lo que Humetría planea agregar; texto fijo, sin datos de nadie
        'tools.nom_035', 'tools.nom_037', 'tools.ley_silla', 'tools.complaints', 'tools.compensation', 'tools.attendance',
        'tools.leave', 'tools.org_chart', 'tools.engagement', 'tools.recruitment', 'tools.onboarding', 'tools.expenses', 'tools.surveys', // guest: la página pública de cada herramienta (ToolPages); texto fijo, sin datos de nadie
        'guides.workday-2027', // guest: la guía de la reforma de jornada; texto fijo, sin datos de nadie
        'blog.index', // guest: el índice público del blog; artículos de archivos .md ya revisados; sin datos de nadie
        'blog.show', // guest: un artículo del blog por su slug; solo los publicados (revisados y con fecha cumplida), un borrador o un slug desconocido da 404; texto fijo, sin datos de nadie
        'blog.sitemap', // guest: el sitemap de los artículos del blog para los buscadores; solo direcciones y fechas
        'demo-requests.store', // landing demo form; throttled + honeypot
        'demo.door', // guest: la puerta de una demostración en vivo (el QR que escanea el público); el código aleatorio de una sesión que abrió la consola y que vence es la credencial; solo entrega trabajadores de la empresa demo y redirige a un enlace de un solo uso de WorkerAccess (/me/{slug}/link/{token}) emitido como la jefa de RH de la demo; un código cerrado, vencido, desconocido o de otra empresa da la misma página; throttled por dirección
        'login', // guest: sign-in form
        'login.store', // guest: sign-in submit
        'password.request', // guest: forgot-password form
        'password.email', // guest: sends the reset link
        'password.reset', // guest: reset form reached from the emailed link
        'password.update', // guest: reset submit
        'two-factor.login', // mid-login: 2FA challenge, user is not authenticated yet
        'two-factor.login.store', // mid-login: 2FA challenge submit
        'passkey.login', // guest: passkey sign-in submit
        'passkey.login-options', // guest: passkey sign-in challenge
        'well-known.passkeys', // spec-mandated discovery document for password managers
        'worker.app-links.apple', // guest: iOS reads at the site's root which app opens the invitation's links (universal links); only app ids and two path patterns, no data of anyone; 404 while not configured
        'worker.app-links.android', // guest: Android reads at the site's root which app, by its package and certificate, opens the site's links (App Links); no data of anyone; 404 while not configured
        'reply-to.show', // guest: quien lee la dirección de respuesta que pidió una empresa puede no tener cuenta; la firma (7 días, ligada a esa dirección) es la credencial; abrirlo no confirma nada; throttled
        'reply-to.confirm', // guest: confirma esa dirección con un clic; la misma firma, que muere si la dirección cambia; throttled
        'invitations.show', // guest: invitation link from the email; the token is the credential
        'invitations.accept', // guest: accepts the invitation; throttled, single-use token
        'survey.show', // guest: survey link from the email; the token is the credential; throttled
        'survey.submit', // guest: submits one guide; throttled, under a lock, once per guide
        'engagement.survey.show', // guest: la persona abre la encuesta de clima o pulso desde su correo; el token del enlace es la credencial; no muestra nada de nadie; un enlace inválido, usado o cancelado no dice por qué; throttled
        'engagement.survey.submit', // guest: envía la encuesta completa una sola vez, bajo candado; el token es la credencial; throttled
        'workers.show', // guest: las personas ven los centros de su empresa y lo que la empresa decidió que todos lean; el enlace permanente (derivado, rotable, desactivable, con vencimiento) es la credencial; sin sesión, sin cookies y sin rastro de quien la abre; el mismo 404 neutro por cualquier causa; throttled por dirección y por enlace
        'workers.center', // guest: las personas ven lo que un centro publica (la política vigente); el enlace permanente es la credencial; un centro ajeno, archivado o inexistente da el mismo 404 neutro que un enlace inventado; sin sesión ni cookies; throttled por dirección y por enlace
        'messaging.webhooks.meta.verify', // guest: el proveedor no tiene cuenta; la firma del cuerpo crudo es la credencial; sin sesión ni cookies; throttled por dirección; tamaño máximo
        'messaging.webhooks.meta.receive', // guest: el proveedor no tiene cuenta; la firma del cuerpo crudo es la credencial; sin sesión ni cookies; throttled por dirección; tamaño máximo
        'messaging.webhooks.resend.receive', // guest: el proveedor no tiene cuenta; la firma del cuerpo crudo es la credencial; sin sesión ni cookies; throttled por dirección; tamaño máximo
        'signatures.verify', // guest: el código aleatorio del acta impresa; muestra solo empresa, tipo, fecha, método, huella y nombre abreviado; nunca texto ni trazo; throttled por dirección
        'complaints.public.show', // guest: la persona presenta su queja sin cuenta, sin sesión y sin cookies; el código del canal es la credencial de la empresa; un código inválido o un canal sin activar dan el mismo 404; throttled por una huella de la dirección
        'complaints.public.centers', // guest: busca los centros de trabajo de la empresa del código para el formulario; solo con el canal abierto; el código es la credencial de la empresa; throttled
        'complaints.public.store', // guest: la persona envía su queja sin cuenta, sin sesión y sin cookies; boleto firmado, trampa para bots y tope por dirección y por día; el código es la credencial de la empresa
        'complaints.follow-up.show', // guest: la persona pide su referencia y su clave; sin cuenta, sin sesión y sin cookies; el código del canal es la credencial de la empresa; throttled
        'complaints.follow-up.open', // guest: la persona abre su caso con la referencia y la clave en el cuerpo; igual respuesta si falla una u otra; throttled por una huella de la dirección
        'complaints.follow-up.messages.store', // guest: la persona escribe en su caso con la referencia y la clave; solo el día, nunca la hora; throttled
        'complaints.follow-up.withdraw', // guest: la persona retira su caso con la referencia y la clave; throttled
        'attendance.device.kiosk.activate', // guest: la pantalla del QR de un centro (tableta fija, sin cuenta) abre su enlace una sola vez: el token del enlace se cambia por un secreto nuevo que solo guarda una cookie httpOnly y el enlace muere; un enlace ya usado, revocado, ajeno o desconocido da el mismo 404; throttled
        'attendance.device.kiosk.show', // guest: la página de la pantalla del QR; el secreto de su cookie httpOnly es la credencial; el mismo 404 por cualquier causa; throttled
        'attendance.device.kiosk.qr', // guest: la pantalla del QR pide el código vigente de su centro (rota cada 30 s); el secreto de su cookie httpOnly es la credencial; el mismo 404 por cualquier causa; throttled
        'attendance.device.kiosk.code', // guest: la página donde una tableta sin cámara escribe el código de seis números de su pantalla nueva; no trae nada de ninguna pantalla ni de nadie; throttled por IP como las demás pantallas
        'attendance.device.kiosk.redeem', // guest: el código de seis números abre la pantalla nueva una sola vez, como su enlace (secreto nuevo en cookie httpOnly; el enlace y el código mueren); se guarda solo su HMAC con la llave de la app y la empresa, vence a los 10 min y cada código aguanta 5 intentos en su empresa (se cuentan antes de comparar, contra todos los códigos que esperan); toda falla da la misma respuesta; throttle estricto: 5/min y 20/h por IP, 10 cada 10 min por empresa
        'attendance.device.kiosk.badge.identify', // guest: la tableta del centro (enmienda C): la credencial es la cookie httpOnly de una pantalla en uso a la que RH permitió marcar (cualquier otra causa, el mismo 404 antes de leer el gafete); el gafete y su PIN nombran a la persona; un gafete desconocido, un PIN equivocado, un bloqueo, un gafete revocado o sin PIN o una persona dada de baja reciben la misma respuesta sin nada de nadie; cinco PIN equivocados bloquean 15 min; responde con un boleto de un solo uso; throttled por pantalla, por IP y por gafete
        'attendance.device.kiosk.badge.first', // guest: la misma pantalla; la persona elige su PIN solo mientras su gafete no tiene uno (la primera vez o tras borrarlo RH); toda falla da la misma respuesta que identify; throttled por pantalla, por IP y por gafete
        'attendance.device.kiosk.badge.mark', // guest: la misma pantalla y el mismo boleto; registra la marca «Tableta del centro» con el gafete, la pantalla y la ubicación de la tableta, con la hora del servidor; throttled por pantalla y por IP
        'attendance.device.kiosk.badge.week', // guest: la misma pantalla y el mismo boleto; la semana en curso o la anterior de la persona (nunca ubicación ni dispositivo); throttled por pantalla y por IP
        'attendance.device.kiosk.badge.confirm', // guest: la misma pantalla y el mismo boleto; confirma la semana anterior firmada con el gafete, con el resumen leído; throttled por pantalla y por IP
        'attendance.device.kiosk.badge.dispute', // guest: la misma pantalla y el mismo boleto; objeta la semana con motivo, firmada con el gafete; throttled por pantalla y por IP
        'signatures.tablet.show', // guest: «Documentos por firmar» en la tableta del centro (spec de firmas §10): la credencial es la cookie httpOnly de una pantalla en uso a la que RH permitió marcar, en una empresa con Asistencia (cualquier otra causa, el mismo 404); la página no trae nada de nadie; throttled por pantalla, por IP y por gafete
        'signatures.tablet.identify', // guest: la misma pantalla (el mismo 404 antes de leer el gafete); el gafete y su PIN nombran a la persona y solo entonces se listan sus documentos que se firman en la tableta; toda falla del gafete da la misma respuesta sin nada de nadie; cinco PIN equivocados bloquean 15 min; responde con un boleto de un solo uso (10 min para leer, ligado a la pantalla y al gafete); throttled por pantalla, por IP y por gafete
        'signatures.tablet.open', // guest: la misma pantalla y el mismo boleto (gastado, ajeno, vencido o de un gafete que ya no vale: «empiece otra vez»); da el texto de un documento de la persona que se firma en la tableta y un boleto ligado a lo que se mostró; throttled por pantalla y por IP
        'signatures.tablet.sign', // guest: la misma pantalla y el boleto del documento abierto; firma con el trazo y el PIN del mismo gafete otra vez, solo el texto que se mostró (si cambió, nada); deja un acta de nivel medio con el gafete; throttled por pantalla, por IP y por gafete
        'attendance.device.punch.show', // guest: la pantalla Marcar de la persona en su dispositivo vinculado (sin cuenta), desde su portal `/me/{slug}` o desde el QR de la pantalla del centro, con su código (que solo vale 60 s); es el Inicio del portal: a quien marcó aquí, a la persona de la sesión o a la que el teléfono recuerda (cookie cifrada de 30 días, atada a una llave en uso) solo la saluda con su nombre y su siguiente paso, nunca sus marcas; la barra del portal lleva sus direcciones y, solo para la persona de la sesión, sus herramientas y el conteo de lo que espera (nunca para alguien más saludado en el mismo navegador); a nadie más le muestra nada; throttled por IP
        'attendance.device.punch.options', // guest: da las opciones WebAuthn para firmar una marca, sin persona ni llaves listadas; el desafío queda ligado a la sesión del navegador, es de un solo uso y vence en 60 s; throttled por IP
        'attendance.device.punch.store', // guest: registra la marca de la persona cuya llave firmó (firma, origen, verificación de la persona, desafío de esta sesión); la persona sale solo de la firma, la empresa solo del slug y la hora del servidor; la firma verificada abre la sesión de la persona por llave (id nuevo) y deja el nombre recordado; una firma inválida, de un dispositivo revocado, de alguien dado de baja o de otra empresa da el mismo 404; throttled por IP y por llave
        'attendance.device.punch.forget', // guest: «¿No es usted?» en la pantalla Marcar: el navegador olvida al instante a quien marcó en él, cierra la sesión de la persona (id nuevo, el viejo se destruye) y borra el nombre recordado; no recibe datos, no lee ni devuelve nada de nadie; throttled por IP
        'attendance.device.agreement.options', // guest: empieza la firma aparte del acuerdo de registro electrónico (criterio 5.1) con el trazo y la versión leída, solo para la persona que Marcar recuerda en esta sesión o cuyo portal está abierto (si no, 404); da las opciones WebAuthn cuyo desafío es el hash del acta, de un solo uso, ligado a esta sesión; una versión vieja, 409 con el texto vigente; throttled por IP
        'attendance.device.agreement.accept', // guest: completa la firma que este navegador empezó (si no, 404) con la llave de esa misma persona; deja el acta y la aceptación de la versión vigente; una firma inválida, una llave de otra persona, una persona dada de baja u otra empresa dan el mismo 404; un acuerdo que cambió en medio, 409 con el texto vigente y nada guardado; throttled por IP y por llave
        'attendance.device.week.show', // guest: la página «Mi semana» de la persona en su dispositivo vinculado (sin cuenta); con una sesión abierta con la llave de la persona trae su semana sin pedir firma (y deja recordada a quien la vio, para empezar el acta de su respuesta); sin sesión, o con una abierta con enlace, no trae nada de nadie; throttled por IP
        'attendance.device.week.record', // guest: «Mi registro», el PDF del registro propio de la persona (Séptima V y Sexta) para esta semana, el mes pasado o los últimos 12 meses; solo con una sesión abierta con su llave (sin ella, o con una abierta con enlace, 403) y solo lo suyo: nunca ubicación ni dispositivo, sin caché; throttled por IP y por llave
        'attendance.device.week.options', // guest: da las opciones WebAuthn para firmar la lectura de una semana, sin persona ni llaves listadas; el desafío queda ligado a la sesión del navegador y solo sirve para la semana (no para marcar), es de un solo uso y vence en 60 s; throttled por IP
        'attendance.device.week.read', // guest: devuelve la semana de la persona cuya llave firmó (sus marcas con hora local, horas y avisos; nunca ubicación ni dispositivo); sin sesión de llave, cada lectura pide su propia firma, abre la sesión de la persona por llave y deja recordada en la sesión, unos minutos, a quien la leyó (solo para empezar el acta de su respuesta); firma inválida, dispositivo revocado, persona dada de baja u otra empresa dan el mismo 404; throttled por IP y por llave
        'attendance.device.week.confirm', // guest: sin firma, empieza el acta de la confirmación (spec «Firma por documento» §8) solo para quien leyó su semana en esta sesión hace unos minutos (si no, 404), y da opciones cuyo desafío es el hash del acta, ligadas a esta sesión; con la firma, completa solo el acta que este navegador empezó y solo con la llave de esa persona (si no, el mismo 404); la bitácora nombra el acta; throttled por IP y por llave
        'attendance.device.week.dispute', // guest: igual que confirmar, con el motivo dentro del texto que el acta congela; sin firma empieza el acta solo para quien leyó su semana aquí; con la firma la completa solo con la llave de esa persona y en el navegador que la empezó (si no, 404); throttled por IP y por llave
        'attendance.device.tickets', // guest: sin sesión, cookies ni CSRF (tras un apagón puede no haberlas): cambia un boleto vigente de la persona, de cualquier edad dentro del horizonte, por un lote nuevo y el contexto; un boleto no sirve sin la firma de una marca y uno más nuevo solo estrecha la cota inferior; la empresa del slug (404 sin el módulo); otro sitio, 403 (RejectCrossSiteRequests); throttled por IP
        'attendance.device.punch.offline', // guest: sin sesión, cookies ni CSRF (tras un apagón puede no haberlas): cada marca del lote (≤ 20) la autoriza su firma, con llave de acceso o con la llave del dispositivo y su pase, más un boleto HMAC de un solo uso que nombra empresa y persona; la persona sale de la firma, la empresa del slug (404 sin el módulo); otro sitio, 403 (RejectCrossSiteRequests); responde por marca; throttled por IP
        'attendance.app.punch.offline', // guest: la entrega de las marcas que la app hizo sin conexión, sin sesión, cookies ni CSRF (puede ir en segundo plano, cuando la llave no abre sesión): cada marca del lote (≤ 20) la autoriza la firma de la llave del teléfono de la app (`offline:` y la huella de la marca) más un boleto HMAC de un solo uso que nombra empresa y persona; la persona sale de la firma, la empresa del slug (404 sin el módulo); responde por marca; throttled por IP
        'attendance.device.correction.options', // guest: da las opciones WebAuthn para firmar una solicitud de corrección, sin persona ni llaves listadas; el desafío queda ligado a la sesión del navegador y solo sirve para corregir (no para marcar ni para la semana), es de un solo uso y vence en 60 s; throttled por IP
        'attendance.device.correction.store', // guest: la persona pide a RH corregir una marca suya o una que olvidó, con motivo y una firma propia de esta acción (un solo uso); la persona sale solo de la firma; una firma inválida, un dispositivo revocado, una persona dada de baja, otra empresa o una marca que no es suya dan el mismo 404; nunca ubicación; throttled por IP y por llave
        'worker.home', // guest: la entrada de la persona trabajadora a su empresa (sin cuenta ni credencial en la dirección); sin sesión muestra la pantalla de entrada sin el nombre de nadie; con sesión (validada en cada petición), su inicio, que redirige a Marcar donde la empresa lleva el registro de jornada; con el nombre recordado y sin sesión, la misma entrada; una empresa desconocida o bloqueada da el mismo 404; throttled por IP
        'worker.enter.options', // guest: da las opciones WebAuthn para entrar con la llave, sin persona ni llaves listadas; el desafío queda ligado a la sesión del navegador y solo sirve para entrar, es de un solo uso y vence en 60 s; throttled por IP
        'worker.enter', // guest: abre la sesión de la persona cuya llave firmó; una firma inválida, una llave revocada, de otra empresa o de alguien dado de baja dan la misma respuesta; regenera la sesión; throttled por IP y por llave
        'worker.leave', // guest: «Salir» borra solo la entrada de la persona en la sesión, la regenera destruyendo el id viejo y borra el nombre recordado; no recibe datos; throttled por IP
        'worker.link.request', // guest: la persona escribe su correo y pide un enlace de un solo uso (30 min); la respuesta es siempre la misma exista o no la persona; solo se envía si exactamente una persona activa de la empresa tiene ese correo; anula los enlaces pedidos antes; throttled por IP y por correo (hash)
        'worker.link.show', // guest: muestra «Continuar» de un enlace de un solo uso sin gastarlo (los filtros de correo abren los enlaces); un enlace usado, anulado, vencido, desconocido, ajeno o de alguien dado de baja muestra la misma pantalla; throttled por IP y por enlace
        'worker.link.open', // guest: gasta el enlace de un solo uso con una actualización condicional (de dos a la vez solo uno gana) y abre la sesión de su persona; regenera la sesión; el mismo resultado para todo enlace que no sirve; throttled por IP y por enlace
        'worker.link.short', // guest: el token de un solo uso es la credencial; solo redirige sin gastarlo: la dirección corta del botón de WhatsApp (`access/{token}`, Meta pone la variable solo al final) busca la empresa por el hash del token y lleva a worker.link.show; un enlace desconocido, usado, anulado o vencido da la misma pantalla de enlace que no sirve, sin empresa; throttled por IP y por enlace
        'worker.notice.short', // guest: la dirección corta del botón de un aviso de WhatsApp (`m/{code}`, Meta pone la variable solo al final y el portal lleva la empresa en medio); el código nombra una página del portal de una empresa, es el mismo para toda su gente y no es credencial: solo redirige a esa página, que pide la llave o la sesión de siempre; un código desconocido da un 404 sin más; throttled por IP
        'worker.pending', // guest: «Pendientes» de la persona trabajadora (sin cuenta ni credencial en la dirección); exige su sesión (sin ella, a la entrada, que la regresa aquí); solo lo que espera a esa persona, contado; throttled por IP
        'worker.account', // guest: «Cuenta» de la persona trabajadora; exige su sesión (sin ella, a la entrada, que la regresa aquí); su nombre, su llave, la del teléfono para marcar sin internet y «Salir»; throttled por IP
        'worker.key.show', // guest: la pantalla para crear una llave en el dispositivo; exige la sesión de la persona (sin ella, a la entrada) y dice si esa sesión no puede (entró con un enlace pedido por la persona o ya tiene 3 llaves); solo el nombre de la propia persona; throttled por IP
        'worker.key.options', // guest: da las opciones WebAuthn para crear la llave de la persona de la sesión; 403 sin sesión o con una que entró con un enlace pedido por la persona, 409 con 3 llaves activas; el desafío es de un solo uso y vence en 60 s; throttled por IP
        'worker.key.store', // guest: guarda la llave verificada de la persona de la sesión (mismas reglas que las opciones, el límite contado bajo candado); bitácora, log y aviso con «No fui yo»; throttled por IP
        'worker.not-me.show', // guest: «No fui yo» desde el correo de una llave nueva; la dirección firmada por la app (30 días) es la credencial: sin firma o alterada 403, llave de otra empresa 404; solo muestra la confirmación; throttled por IP
        'worker.not-me.confirm', // guest: confirma «No fui yo» con la misma dirección firmada: anula la llave, cierra las sesiones de la persona (valid_after), anula sus enlaces, avisa al contacto de la empresa y queda en la bitácora; una vez; throttled por IP
        'worker.app.manifest', // guest: el manifest de la app instalable de una empresa (nombre comercial, íconos y dirección de inicio); sin sesión, sin cookies ni persona en la respuesta; el mismo 404 para una empresa que no existe y una bloqueada; throttled por IP
        'worker.app.sw', // guest: el service worker de la app instalable de una empresa; sin sesión ni cookies; no lee datos: solo guarda archivos del build y el cascarón; con PWA_SW_KILL se desregistra; throttled por IP
        'worker.app.offline', // guest: el cascarón de la app instalable (sin conexión): sin sesión ni cookies, sin scripts en línea ni datos de nadie; el mismo 404 para una empresa que no existe y una bloqueada; throttled por IP
        'sso.start', // guest: starts the sign-in with the identity provider of the company in the address; the same 404 for a company that does not exist, has no SSO in its plan, switched it off or proved no domain; state, nonce and PKCE in the session; throttled per address
        'sso.callback', // guest: the identity provider comes back here with a code; the session of the start (state, nonce, PKCE verifier, company) is the credential, the ID token must name our issuer, client and nonce, and its email must be a verified one at a domain the company proved, of someone who is already a member; never creates an account; the same generic refusal for everything else; throttled per address
        'sso.staff.start', // guest: starts the sign-in of Humetría's staff with the platform provider (state, nonce, PKCE in the session); 404 when none is configured; throttled per address
        'sso.staff.callback', // guest: the provider comes back with a code; the session of the start is the credential, the ID token must name our issuer, client and nonce, with a verified email at the staff domain of an existing account that holds a platform role; never creates an account; the same generic refusal for everything else; throttled per address
        'sso.discover', // guest: finds the company whose proven domain is the one after the @ of a work email and sends there; the same generic refusal when none has it or SSO is not available; throttled per address
        'company.login', // guest: the sign-in of the company in the address, with its brand (M4); a GET only, its form posts to the general login.store (same throttles and answers, nothing says who belongs to the company); the same 404 for a company that does not exist, or that a person suspended or archived; noindex, no SSR; whoever is signed in is sent into the company
        'report.shared', // guest: a report from a temporary link (48 h at most, revocable); the token is the credential; throttled
        'report.shared.print', // guest: the printed document of the same report, under the same link, expiry, revocation and throttle; the same 404 when it opens nothing; never indexed nor cached
        'careers.index', // guest: Página pública de vacantes de la empresa, sin sesión ni datos personales; el slug de la empresa no es credencial; una empresa desconocida, bloqueada o sin Reclutamiento da el mismo 404; throttled por una huella de la dirección
        'careers.show', // guest: Página pública de vacantes de la empresa, sin sesión ni datos personales: una vacante abierta y pública; cerrada, en pausa o en borrador da 410; interna o ajena, 404; throttled por una huella de la dirección
        'careers.apply', // guest: Postulación sin cuenta: boleto firmado, trampa para bots y tope por dirección; sin sesión ni cookies; una vacante cerrada o en pausa da 410, una que nunca se publicó, 404
        'signup.show', // guest: la persona pide su alta desde el enlace o el QR de su centro, sin cuenta, sin sesión y sin cookies; el token del enlace es la credencial; uno desconocido o de una empresa bloqueada da el mismo 404 sin empresa; throttled por una huella de la dirección
        'signup.store', // guest: la persona envía su solicitud de alta: boleto firmado, trampa para bots, tope por dirección y por enlace; sin sesión ni cookies; queda pendiente hasta que RH la revisa
        'careers.status.enter', // guest: el enlace personal del candidato desde su correo: un token aleatorio de un solo uso que vence en 7 días; abrirlo no lo gasta (solo muestra «Ver mi postulación»); throttled por dirección y por enlace
        'careers.status.open', // guest: «Ver mi postulación» gasta el enlace (un UPDATE condicional: de dos a la vez solo uno gana) y abre una cookie firmada de una hora, solo bajo /empleos/{company}/seguimiento; desde este sitio
        'careers.status.show', // guest: el estado de las postulaciones del candidato de la cookie firmada (de esta empresa y de su hora); sin ella, la misma pantalla de enlace vencido; sin sesión ni nombres internos de etapas
        'careers.status.withdraw', // guest: el candidato de la cookie retira una postulación activa suya; una ajena o ya cerrada da 404; desde este sitio
        'careers.status.data', // guest: el candidato de la cookie pide sus datos (ARCO); una abierta no se repite; desde este sitio
        'careers.status.ai', // guest: el candidato de la cookie se opone a la revisión con IA; desde este sitio
        'careers.data.enter', // guest: el enlace de la respuesta a una solicitud de acceso (R27): token aleatorio de un solo uso que vence en 7 días; abrirlo no lo gasta (solo muestra «Descargar mis datos»); throttled; sin sesión, sirve aunque la persona esté bloqueada
        'careers.data.download', // guest: «Descargar mis datos» gasta el enlace (UPDATE condicional) y baja el ZIP, en la bitácora como exportación del candidato; desde este sitio
        'careers.status.pool', // guest: el candidato de la cookie renueva su permiso de la bolsa de talento (un consentimiento nuevo); sin bolsa vigente no hace nada; desde este sitio
        'careers.status.pool.leave', // guest: el candidato de la cookie sale de la bolsa de talento al instante (revoca su consentimiento); sin bolsa vigente no hace nada; desde este sitio
        'careers.status.whatsapp', // guest: el candidato de la cookie da o retira su permiso de WhatsApp; desde este sitio
        'careers.status.offers.accept', // guest: el candidato de la cookie acepta la oferta vigente de una postulación suya (versión, hora UTC, IP y navegador como constancia); una ajena da 404; desde este sitio
        'careers.status.offers.decline', // guest: el candidato de la cookie declina esa oferta, sin motivo; una ajena da 404; desde este sitio
        'careers.status.link', // guest: pedir un enlace nuevo por correo: la misma respuesta exista o no el correo; throttled por dirección y por correo; desde este sitio
        'compensation.report.shared', // guest: the report of a contract scenario from a temporary link (7 days at most, revocable); groups under the minimum folded into Otros, no annex, nobody named; the token is the credential; throttled
        'compensation.report.shared.print', // guest: the printed document of the same report, under the same link, expiry, revocation and throttle, the same groups folded and nobody named; the same 404 when it opens nothing; never indexed nor cached
        'surveys.respond.show', // guest: la persona abre una encuesta de su empresa desde su correo; el token del enlace es la credencial y sirve una vez; abrirla no gasta el enlace (los filtros de correo abren los enlaces); throttle por enlace y por dirección; no-store y sin referrer
        'surveys.respond.submit', // guest: la misma encuesta: el token del enlace es la credencial y sirve una vez; bajo el candado de la aplicación y de la invitación, que solo registra «ya contestó»; quién contesta lo pone la invitación, nunca la persona; throttle por enlace y por dirección
        'surveys.open.show', // guest: enlace abierto: sirve muchas veces por diseño, solo con la aplicación abierta, con throttle por enlace y por dirección; sin cuenta, el token es la credencial; las preguntas solo viajan mientras toma respuestas; no-store y sin referrer
        'surveys.kiosk.show', // guest: tableta: la credencial es la cookie cifrada del equipo, vale para una aplicación abierta y la valida cada petición; no-store y sin referrer
        'surveys.kiosk.submit', // guest: tableta: la credencial es la cookie cifrada del equipo, vale para una aplicación abierta y la valida cada petición; bajo el candado de la aplicación
        'surveys.open.submit', // guest: enlace abierto: sirve muchas veces por diseño, solo con la aplicación abierta, con throttle por enlace y por dirección; bajo el candado de la aplicación
        'worker.api.invitations.preview', // guest: la app sin sesión muestra la empresa de una invitación; el token del cuerpo es la credencial, no se gasta ni nombra a la persona; sin sesión, cookies ni CSRF; throttle por dirección y por invitación
        'worker.api.registrations.store', // guest: la app registra el teléfono con la invitación; el token del cuerpo es la credencial de un solo uso, con la firma de la llave sobre un reto; sin sesión, cookies ni CSRF; throttle por dirección y por invitación
        'worker.api.sessions.challenge', // guest: la app pide el reto para entrar; la respuesta es igual exista o no la llave; sin sesión, cookies ni CSRF; throttle por dirección y por llave
        'worker.api.sessions.store', // guest: la app entra firmando el reto con la llave de su teléfono (la credencial); sin sesión, cookies ni CSRF; throttle por dirección y por llave
        'operations.status', // guest: el monitor externo (Cloudflare) sin cuenta; solo dice si las colas procesan y el scheduler late, sin nombres, conteos, empresas ni personas; throttle por dirección y no-store
    ];
}

/**
 * Unnamed routes the framework registers and Laravel gives no way to name, keyed by URI.
 *
 * @return list<string>
 */
function unnamedPublicUris(): array
{
    return [
        'up', // health check from bootstrap/app.php `health:`; load balancers must reach it unauthenticated
    ];
}

/** @return list<LaravelRoute> */
function appRoutes(): array
{
    return array_values(Route::getRoutes()->getRoutes());
}

/**
 * Resolved the way the router runs them: groups expanded (and aliases, once the HTTP kernel registered them), so `auth` inside a middleware group
 * (Horizon wraps its routes in a `horizon` group built from config/horizon.php) counts too. A page of the person who works
 * (`me/{slug}/...`) takes their session instead (RequireWorkerSession: without it, to enter; it never makes the person the
 * user of the request). The app's API takes the session of its phone the same way (RequireAppSession: without it, 401).
 */
function requiresAuthentication(LaravelRoute $route): bool
{
    return collect(Route::gatherRouteMiddleware($route))
        ->contains(fn (mixed $middleware): bool => is_string($middleware)
            && (in_array($middleware, ['auth', Authenticate::class, RequireWorkerSession::class, RequireAppSession::class], true) || Str::startsWith($middleware, ['auth:', Authenticate::class.':'])));
}

test('every route has a name', function () {
    $unnamed = collect(appRoutes())
        ->filter(fn (LaravelRoute $route): bool => $route->getName() === null && ! in_array($route->uri(), unnamedPublicUris(), true))
        ->map(fn (LaravelRoute $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($unnamed)->toBe([]);
});

test('every route requires authentication unless it is in the public allowlist', function () {
    $unprotected = collect(appRoutes())
        ->reject(fn (LaravelRoute $route): bool => requiresAuthentication($route))
        ->reject(fn (LaravelRoute $route): bool => in_array($route->getName(), publicRouteNames(), true) || in_array($route->uri(), unnamedPublicUris(), true))
        ->map(fn (LaravelRoute $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($unprotected)->toBe([]);
});

test('the public allowlist has no stale entries', function () {
    $names = collect(appRoutes())->map(fn (LaravelRoute $route): ?string => $route->getName())->filter()->all();
    $uris = collect(appRoutes())->map(fn (LaravelRoute $route): string => $route->uri())->all();

    expect(array_values(array_diff(publicRouteNames(), $names)))->toBe([])
        ->and(array_values(array_diff(unnamedPublicUris(), $uris)))->toBe([]);
});

test('the sessionless routes take no session, cookies nor forgery check', function (string $name) {
    $route = Route::getRoutes()->getByName($name) ?? throw new LogicException("No route named {$name}.");
    $middleware = Route::gatherRouteMiddleware($route);

    expect($middleware)->not->toContain(Illuminate\Session\Middleware\StartSession::class)
        ->and($middleware)->not->toContain(Illuminate\Cookie\Middleware\EncryptCookies::class)
        ->and($middleware)->not->toContain(Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class)
        ->and($middleware)->not->toContain(Illuminate\View\Middleware\ShareErrorsFromSession::class)
        ->and($middleware)->not->toContain(Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
})->with(['worker.app.manifest', 'worker.app.sw', 'worker.app.offline', 'careers.index', 'careers.show', 'careers.apply', 'careers.status.enter', 'careers.status.open', 'careers.status.show', 'careers.status.withdraw', 'careers.status.data', 'careers.status.ai', 'careers.status.pool', 'careers.status.pool.leave', 'careers.status.whatsapp', 'careers.data.enter', 'careers.data.download', 'careers.status.offers.accept', 'careers.status.offers.decline', 'careers.status.link', 'signup.show', 'signup.store', 'worker.api.invitations.preview', 'worker.api.registrations.store', 'worker.api.sessions.challenge', 'worker.api.sessions.store', 'worker.api.home', 'worker.api.session.destroy', 'worker.api.device.destroy', 'attendance.app.punch.show', 'attendance.app.punch.challenge', 'attendance.app.punch.store', 'attendance.app.agreement.challenge', 'attendance.app.agreement.accept', 'attendance.app.week.show', 'attendance.app.schedule.show', 'attendance.app.week.challenge', 'attendance.app.week.answer', 'attendance.app.corrections.challenge', 'attendance.app.corrections.store', 'attendance.app.punch.tickets', 'attendance.app.punch.offline', 'leave.app.show', 'leave.app.preview', 'leave.app.requests.store', 'leave.app.requests.cancel', 'expenses.app.show', 'expenses.app.requests.show', 'expenses.app.pending.store', 'expenses.app.invoices.read', 'expenses.app.pending.update', 'expenses.app.pending.receipt', 'expenses.app.pending.destroy', 'expenses.app.pending.file', 'expenses.app.requests.store', 'expenses.app.advances.store', 'expenses.app.requests.lines.store', 'expenses.app.requests.lines.file', 'expenses.app.requests.proof', 'expenses.app.requests.nothing', 'expenses.app.pending.move', 'expenses.app.requests.cancel', 'expenses.app.requests.lines.receipt', 'expenses.app.requests.lines.remove', 'onboarding.app.show', 'onboarding.app.documents.store', 'onboarding.app.data.update', 'signatures.app.show', 'signatures.app.challenge', 'signatures.app.store', 'signatures.app.actas.index', 'signatures.app.actas.print', 'attendance.app.marks.signed', 'attendance.app.corrections.index', 'worker.api.notices.show', 'worker.api.notices.update', 'notifications.app.push.store', 'notifications.app.push.destroy']);

test('the person\'s pages that take their session also enter the company of their address first', function () {
    $pages = collect(appRoutes())->filter(fn (LaravelRoute $route): bool => in_array(RequireWorkerSession::class, Route::gatherRouteMiddleware($route), true));

    expect($pages)->not->toBeEmpty();

    foreach ($pages as $route) {
        $middleware = Route::gatherRouteMiddleware($route);

        expect($route->uri())->toStartWith('me/{tenant}/')
            ->and(array_search(App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant::class, $middleware, true))->toBeLessThan(array_search(RequireWorkerSession::class, $middleware, true));
    }
});

test('in «Gastos» of the app, only what asks for money or moves it takes a recent proof: what the person keeps takes the session', function () {
    $proven = collect(appRoutes())
        ->filter(fn (LaravelRoute $route): bool => str_starts_with((string) $route->getName(), 'expenses.app.'))
        ->filter(fn (LaravelRoute $route): bool => in_array(App\Modules\WorkerAccess\Http\Middleware\RequireAppProof::class, Route::gatherRouteMiddleware($route), true))
        ->map(fn (LaravelRoute $route): ?string => $route->getName())
        ->sort()->values()->all();

    expect($proven)->toBe(['expenses.app.advances.store', 'expenses.app.pending.move', 'expenses.app.requests.cancel', 'expenses.app.requests.lines.receipt', 'expenses.app.requests.lines.remove', 'expenses.app.requests.nothing', 'expenses.app.requests.proof', 'expenses.app.requests.store']);
});

test('what asks for a recent proof takes the person\'s session first', function () {
    $delicate = collect(appRoutes())->filter(fn (LaravelRoute $route): bool => in_array(App\Modules\WorkerAccess\Http\Middleware\RequireRecentProof::class, Route::gatherRouteMiddleware($route), true));

    foreach ($delicate as $route) {
        $middleware = Route::gatherRouteMiddleware($route);

        expect(array_search(RequireWorkerSession::class, $middleware, true))->toBeInt()->toBeLessThan(array_search(App\Modules\WorkerAccess\Http\Middleware\RequireRecentProof::class, $middleware, true));
    }
});

/**
 * The addresses that carry a credential, each with its reason. A credential in an address leaks through history, logs,
 * shared screens and forwarded emails: the person who works never has one that serves more than once (goal 1 of the
 * WorkerAccess design). Their pages read the session; the ones here are single-use, signed, or not the person's.
 *
 * @return array<string, string>
 */
function credentialAddresses(): array
{
    return [
        // The person's, single use.
        'worker.link.show' => 'el enlace de entrada: un solo uso, vence en 48 h (RH) o 30 min (la persona); mostrarlo no lo gasta',
        'worker.link.open' => 'gasta el mismo enlace de entrada al abrir la sesión: de dos a la vez solo uno gana',
        'worker.link.short' => 'el mismo enlace de entrada sin la empresa en la dirección (botón de WhatsApp): solo redirige a worker.link.show, nunca lo gasta',
        'worker.not-me.show' => '«No fui yo»: {credential} es el id de la llave; la credencial es la firma de la app (signed, 30 días) y solo revoca',
        'worker.not-me.confirm' => '«No fui yo»: la misma dirección firmada; revoca una vez',
        // Not the person's: a screen, an anonymous survey, a company's channel, a report shared for a while.
        'attendance.device.kiosk.activate' => 'la pantalla del QR de un centro (no una persona) cambia el enlace por una cookie y el enlace muere',
        'survey.show' => 'encuesta anónima NOM-035: el enlace es de un solo uso y no identifica a nadie ante RH',
        'survey.submit' => 'la misma encuesta: envía una guía, una vez',
        'engagement.survey.show' => 'encuesta anónima de clima o pulso, de un solo uso',
        'engagement.survey.submit' => 'la misma encuesta: se envía una vez',
        'complaints.public.show' => 'el código del canal de denuncias es de la empresa, no de una persona',
        'complaints.public.centers' => 'el mismo código de la empresa',
        'complaints.public.store' => 'el mismo código de la empresa',
        'complaints.follow-up.show' => 'el mismo código de la empresa; la referencia y la clave del caso van en el cuerpo',
        'complaints.follow-up.open' => 'el mismo código de la empresa',
        'complaints.follow-up.messages.store' => 'el mismo código de la empresa',
        'complaints.follow-up.withdraw' => 'el mismo código de la empresa',
        'worker.notice.short' => 'el botón de un aviso de WhatsApp: el código nombra una página del portal de la empresa, el mismo para toda su gente; no abre nada, solo redirige a la página, que pide la llave o la sesión',
        'workers.show' => 'la página de trabajadores de la empresa: un enlace de toda la empresa, rotable, sin nada de nadie',
        'workers.center' => 'la misma página, por centro',
        'report.shared' => 'un reporte de RH compartido por 48 h como máximo, revocable',
        'report.shared.print' => 'el mismo reporte compartido, impreso: el mismo enlace, vencimiento y revocación',
        'compensation.report.shared' => 'un escenario de compensación compartido por 7 días como máximo, revocable',
        'compensation.report.shared.print' => 'el mismo escenario compartido, impreso: el mismo enlace, vencimiento y revocación',
        'password.reset' => 'restablecer la contraseña de una cuenta del panel: el token de Fortify es de un solo uso y vence',
        'invitations.show' => 'la invitación de un miembro del panel: un solo uso',
        'invitations.accept' => 'la misma invitación: se acepta una vez',
        'blog.show' => 'no es credencial: el slug público de un artículo, el mismo para todo el mundo',
        'careers.index' => 'no es credencial: el slug público de la empresa, el mismo para todo el mundo',
        'careers.show' => 'no es credencial: los slugs públicos de la empresa y de la vacante',
        'careers.apply' => 'no es credencial: los mismos slugs públicos; el boleto firmado va en el cuerpo',
        'signup.show' => 'el enlace de alta de un centro de trabajo: de RH, no de una persona; sirve muchas veces por diseño, vence a los 14 días y RH lo pausa o lo cierra; throttled por dirección',
        'signup.store' => 'el mismo enlace de alta: solo deja una solicitud pendiente que RH revisa; boleto firmado, tope por dirección y por enlace',
        'careers.status.enter' => 'el enlace personal del candidato: un solo uso, vence en 7 días; mostrarlo no lo gasta',
        'careers.status.open' => 'gasta el mismo enlace al abrir la cookie de una hora: de dos a la vez solo uno gana',
        'careers.status.show' => 'no es credencial: el slug público de la empresa; la credencial es la cookie firmada',
        'careers.status.withdraw' => 'no es credencial: el slug de la empresa y el id de la postulación; la credencial es la cookie firmada',
        'careers.status.data' => 'no es credencial: el slug público de la empresa; la credencial es la cookie firmada',
        'careers.status.ai' => 'no es credencial: el slug público de la empresa; la credencial es la cookie firmada',
        'careers.data.enter' => 'el enlace de la respuesta a una solicitud de acceso: un solo uso, vence en 7 días; mostrarlo no lo gasta',
        'careers.data.download' => 'gasta el mismo enlace al descargar: de dos a la vez solo uno gana',
        'careers.status.pool' => 'no es credencial: el slug público de la empresa; la credencial es la cookie firmada',
        'careers.status.pool.leave' => 'no es credencial: el slug público de la empresa; la credencial es la cookie firmada',
        'careers.status.whatsapp' => 'no es credencial: el slug público de la empresa; la credencial es la cookie firmada',
        'careers.status.offers.accept' => 'no es credencial: el slug de la empresa y el id de la oferta; la credencial es la cookie firmada',
        'careers.status.offers.decline' => 'no es credencial: el slug de la empresa y el id de la oferta; la credencial es la cookie firmada',
        'careers.status.link' => 'no es credencial: el slug público de la empresa; el correo va en el cuerpo',
        'demo.door' => 'la puerta de la empresa demo: el código es de una sesión en vivo, no de una persona; vence en horas, la sala la cierra y cada escaneo recibe un enlace de entrada de un solo uso',
        'signatures.verify' => 'el código del QR de un acta impresa: de un acta, no de una persona; sirve muchas veces por diseño, solo lee empresa, tipo, fecha, método, huella e iniciales, con throttle por dirección',
        'surveys.respond.show' => 'el token del enlace es la credencial y sirve una vez',
        'surveys.respond.submit' => 'el token del enlace es la credencial y sirve una vez',
        'surveys.open.show' => 'enlace abierto: sirve muchas veces por diseño, solo con la aplicación abierta, con throttle por enlace y por dirección',
        'surveys.open.submit' => 'enlace abierto: sirve muchas veces por diseño, solo con la aplicación abierta, con throttle por enlace y por dirección',
    ];
}

/** The parameter names that can only be a credential, whatever their shape. */
const CREDENTIAL_PARAMETER = '/token|code|secret|key|credential|signature|hash|link/i';

/**
 * The routes reachable without an account of the panel whose address carries a credential: a parameter named like one, or
 * any other than the company's slug that is not a record's UUID or a date (a record the session authorizes is not a
 * credential).
 *
 * @return list<string>
 */
function addressesWithCredentials(): array
{
    return collect(appRoutes())
        ->filter(fn (LaravelRoute $route): bool => in_array($route->getName(), publicRouteNames(), true) || in_array(RequireWorkerSession::class, Route::gatherRouteMiddleware($route), true) || in_array(RequireAppSession::class, Route::gatherRouteMiddleware($route), true))
        ->filter(fn (LaravelRoute $route): bool => collect($route->parameterNames())->contains(fn (string $name): bool => $name !== 'tenant'
            && (preg_match(CREDENTIAL_PARAMETER, $name) === 1 || ! in_array($route->wheres[$name] ?? null, ['[\da-fA-F]{8}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{12}', '\d{4}-\d{2}-\d{2}'], true))))
        ->map(fn (LaravelRoute $route): string => (string) $route->getName())
        ->values()
        ->all();
}

test('no address of the person who works carries a credential that serves more than once', function () {
    expect(array_values(array_diff(addressesWithCredentials(), array_keys(credentialAddresses()))))->toBe([])
        ->and(array_values(array_diff(array_keys(credentialAddresses()), addressesWithCredentials())))->toBe([]);

    // Under the person's addresses only the single-use ones: the entrance link, «No fui yo» (signed) and the screen of a center.
    $personal = collect(appRoutes())
        ->filter(fn (LaravelRoute $route): bool => array_key_exists((string) $route->getName(), credentialAddresses()) && Str::startsWith($route->uri(), ['me/', 'a/', 'portal']))
        ->map(fn (LaravelRoute $route): string => (string) $route->getName())->sort()->values()->all();
    expect($personal)->toBe(['attendance.device.kiosk.activate', 'worker.link.open', 'worker.link.show', 'worker.not-me.confirm', 'worker.not-me.show'])
        ->and((Route::getRoutes()->getByName('worker.not-me.show') ?? throw new LogicException)->gatherMiddleware())->toContain('signed:relative')
        ->and((Route::getRoutes()->getByName('worker.not-me.confirm') ?? throw new LogicException)->gatherMiddleware())->toContain('signed:relative');
});

test('a page of the person that took a token in its address would be caught', function (string $uri) {
    Route::get($uri, fn (): string => '')->middleware([App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant::class, RequireWorkerSession::class])->name('portal.sample.show');
    Route::getRoutes()->refreshNameLookups();

    expect(addressesWithCredentials())->toContain('portal.sample.show');
})->with([
    'a token' => 'me/{tenant:slug}/sample/{token}',
    'anything that is not a record' => 'me/{tenant:slug}/sample/{person}',
]);

# Auditoría de operación y preparación de producción — Humetria

Fecha: 2026-11-30. Alcance: Dockerfile, `compose.production.yaml`, `.env.production.example`, `config/*.php`, `bootstrap/app.php`,
`routes/console.php`, `.github/workflows/*`, `docs/operations/*`, `docs/setup.md`. Solo lectura; no se tocó producción ni se corrió la suite.

Etiquetas: **CONFIRMADO** (se ve en el repo), **PLAUSIBLE** (el código lo permite, no lo reproduje), **VERIFICAR EN PRODUCCIÓN**
(depende de Dokploy, DNS, Resend o PostHog, que no se ven desde el repo).

---

## Crítico

### C1. Los archivos de las empresas viven en un volumen local sin respaldo documentado
- **Dónde:** `compose.production.yaml:32-33` y `:170-171` (volumen `humetria-storage` → `storage/app`); `.env.production.example:44`
  (`FILESYSTEM_DISK=local`); `config/filesystems.php` (los ocho discos de módulo —`telework_files`, `seating_files`,
  `intervention_files`, `disclosure_files`, `expense_files`, `recruitment_files`, `onboarding_files`— caen en `local`; `careers_images` y los logos, en discos
  públicos del mismo volumen).
- **Escenario:** el VPS pierde el disco, o alguien borra el volumen al recrear el servicio en Dokploy. El comentario de
  `compose.production.yaml:10` solo habla de respaldar Postgres a S3; del volumen no dice nada, y `grep` de «respaldo/backup/restaur» en
  `docs/operations` no encuentra ningún procedimiento.
- **Impacto para el primer cliente:** se pierden INE, CURP y comprobantes de domicilio del expediente de ingreso, CV, cartas oferta
  firmadas, evidencias de NOM-035/NOM-037/Ley Silla y comprobantes de Gastos. La base seguiría apuntando a archivos que ya no existen,
  y es justo la evidencia que la empresa presenta ante la STPS.
- **Arreglo:** respaldo programado del volumen fuera del servidor (VERIFICAR si Dokploy lo ofrece para volúmenes) o mover los discos privados a S3, y escribirlo en un runbook.
- **Estado:** CONFIRMADO que no hay respaldo ni runbook en el repo · VERIFICAR EN PRODUCCIÓN si existe uno configurado a mano en Dokploy.

### C2. No hay procedimiento de restauración de Postgres ni prueba de que el respaldo sirve
- **Dónde:** `compose.production.yaml:10` es la única mención («backups programados a S3 desde su UI»). No existe `docs/operations/` de
  respaldos; `docs/operations/ssr.md:99-110` (rollback) solo cambia la imagen, no la base.
- **Escenario:** una migración mala o un borrado accidental con un cliente dentro. Nadie ha escrito ni ensayado cómo restaurar, cuánto
  tarda ni cuántos datos se pierden (frecuencia y retención del respaldo desconocidas).
- **Impacto:** horas o días sin servicio y pérdida de respuestas de una campaña en curso, que no se pueden volver a pedir (enlace de un solo uso).
- **Arreglo:** runbook de respaldo y restauración con RPO/RTO, y un ensayo de restauración a una base aparte antes del alta del cliente.
- **Estado:** CONFIRMADO que falta el runbook · VERIFICAR EN PRODUCCIÓN que el respaldo esté activo, su frecuencia y que restaure.

### C3. `APP_KEY` no tiene resguardo documentado y sin ella el respaldo de la base es ilegible
- **Dónde:** `.env.production.example:7` (vive solo en Environment de Dokploy); `app/Modules/Organization/Support/EloquentIdentityDocuments.php:47`
  y `app/Modules/Organization/Models/Employee.php:46` (CURP/RFC/NSS cifrados y con huella HMAC de `APP_KEY`); `docs/operations/pwa.md:76-81`.
- **Escenario:** se pierde el VPS o el proyecto de Dokploy. La base se restaura de S3 pero la llave no estaba en otro lado.
- **Impacto:** quedan ilegibles las columnas cifradas (CURP, RFC, NSS, sesiones) y se invalidan boletos de asistencia y enlaces firmados. Además, rotarla exige recalcular a mano las huellas
  (`pwa.md:79-81`) y no hay comando para eso (en `app/` la huella solo se escribe en `EloquentIdentityDocuments.php:47`; `APP_PREVIOUS_KEYS` solo lo
  leen `OfflineTicket.php:114`, `PageLink.php:63` y `OfflinePasses.php:96`): tras una rotación la unicidad de CURP por empresa deja de valer contra las filas viejas.
- **Arreglo:** guardar `APP_KEY` (y `MESSAGING_RECIPIENT_KEYS`, VAPID) en un gestor de secretos fuera del VPS y escribir un solo runbook de rotación con su comando.
- **Estado:** CONFIRMADO que no hay runbook ni comando · VERIFICAR EN PRODUCCIÓN si la llave está copiada en otro lugar.

### C4. El aviso de privacidad publicado dice «pendiente de revisión legal» y no hay términos ni contrato de encargado
- **Dónde:** `resources/js/components/landing/privacy-notice-content.ts:20` y sus usos en `:96`, `:109`, `:122`, `:150`, `:161`
  (analítica, Humi, mensajería, plazo de conservación y procedimiento ARCO). `routes/web.php:22-27` es la única ruta legal: no hay
  términos de servicio ni contrato de encargado/remisión (grep en `routes/` y `resources/js`). El aviso no menciona a Anthropic
  (0 coincidencias), aunque Humi le manda texto del panel.
- **Escenario:** el área legal del cliente abre `/privacy-notice` antes de firmar y lee, en el texto público, que cinco secciones están
  sin revisar, que no hay plazo de conservación ni procedimiento ARCO. Pide el contrato de encargado (LFPDPPP: la empresa es responsable
  de los datos de sus trabajadores y Humetria el encargado) y no existe.
- **Impacto:** bloquea la firma o deja a Humetria tratando datos sensibles (Guía I, denuncias, expedientes) sin base contractual, con
  transferencias a EE. UU. (PostHog, Resend, Meta, Anthropic) sin listar completas.
- **Arreglo:** revisión legal del aviso, lista completa de subencargados, y tener términos de servicio y contrato de encargado antes del alta.
- **Estado:** CONFIRMADO el texto del aviso y la falta de Anthropic y de una página de términos · VERIFICAR fuera del repo si ya existe un contrato de
  encargado o términos en papel (un contrato así normalmente no vive en el código).

---

## Alto

### A1. La plantilla de producción manda el correo por SMTP; por SMTP no hay seguimiento de entrega ni rebotes
- **Dónde:** `.env.production.example:55-60` (`MAIL_MAILER=smtp`, sin `RESEND_API_KEY`); `tests/Unit/EnvExampleTest.php:13-14` (afirma
  «mail goes through SMTP»); contradice `docs/operations/resend-webhook.md:3-6` («sale por la API de Resend, no por SMTP: por SMTP … ningún
  evento regresa con algo nuestro») y `app/Modules/Messaging/Providers/MailTrackingServiceProvider.php:37`.
- **Escenario:** quien arma o reconstruye el entorno sigue la plantilla. Las invitaciones salen, pero los eventos de Resend no se pueden
  ligar a ningún mensaje.
- **Impacto:** RH lanza su primera campaña y el panel nunca muestra «entregado» ni «rebotó»; los correos mal escritos quedan como
  enviados y la participación baja sin que nadie sepa por qué.
- **Arreglo:** poner `MAIL_MAILER=resend` y `RESEND_API_KEY=` en `.env.production.example` y corregir la razón en `EnvExampleTest`.
- **Estado:** CONFIRMADO en el repo · VERIFICAR EN PRODUCCIÓN qué valor tiene hoy Dokploy.

### A2. Las alertas dependen de pasos manuales que el propio manual lista como pendientes
- **Dónde:** `docs/operations/observability.md:102-109` («Crear las 7 alertas», «Confirmar en producción que PostHog Logs recibe el lote»);
  `.env.production.example:91` (`POSTHOG_PROJECT_TOKEN=` vacío: sin token no sale ningún log ni excepción);
  `.github/workflows/synthetic.yml:3-6` (la única alarma automática revisa solo la landing).
- **Escenario:** Horizon se cae o el scheduler muere un viernes. La landing sigue en verde, así que `synthetic.yml` no avisa.
- **Impacto:** las invitaciones no salen, las campañas no cierran, los días de asistencia no se cierran, y el primero en notarlo es el cliente.
  Sin PostHog, los logs viven solo en Docker con tope de 100 MB por contenedor (`compose.production.yaml:19-23`).
- **Arreglo:** crear y probar las 7 alertas (apagar el scheduler 15 min en una ventana) y agregar un chequeo externo de `/up` o del login.
- **Estado:** CONFIRMADO que están documentadas como pendientes · VERIFICAR EN PRODUCCIÓN si ya se crearon.

### A3. Cada merge a `main` despliega solo, con corte de servicio y migraciones automáticas, a cualquier hora
- **Dónde:** `.github/workflows/deploy.yml:6-10` y `:85-95` (despliegue automático tras el CI); `compose.production.yaml:46-59`
  (una sola réplica de `web`, `AUTORUN_ENABLED` con `migrate --force` al arrancar, `start_period: 120s`).
- **Escenario:** se fusiona un PR a las 8:55 de un lunes. Compose reemplaza `web`; mientras arranca (cachés + migraciones) no hay quien
  responda. `horizon` y `scheduler` esperan a que `web` esté sano (`depends_on … service_healthy`, `:71-73`, `:91-93`): si una migración fallida
  impide que `web` arranque (comportamiento de AUTORUN de la imagen base, VERIFICAR), se cae todo.
- **Impacto:** personas marcando entrada o contestando una encuesta ven un error del proxy; una migración mala deja todo caído sin
  respaldo previo. Volver a la imagen anterior no deshace el esquema (`ssr.md:105`).
- **Arreglo:** con cliente dentro, desplegar en ventana (aprobación manual en `deploy.yml`) y tomar un respaldo antes de cada migración.
- **Estado:** CONFIRMADO el diseño · VERIFICAR EN PRODUCCIÓN cuánto dura el corte real.

### A4. Textos legales que la app genera para el cliente siguen marcados `TODO-LEGAL`
- **Dónde:** 20 marcas («a lawyer validates … before production»): `app/Support/Writing/WrittenTemplate.php:9`; en
  `app/Modules/Disclosure/Support/Writing/`: `PolicyTemplate.php:21`, `PreventionTemplate.php:19`, `HealthTemplate.php:16`, `ViolenceTemplate.php:18`,
  `ComplaintTemplate.php:17`; en `app/Modules/Telework/Support/Writing/`: `PolicyTemplate.php:18,64,86,98`, `CommitteeTemplate.php:17`,
  `ImplementationTemplate.php:18,83`, `ReversibilityTemplate.php:17`, `MaintenanceTemplate.php:17`, `RiskTemplate.php:17,78`,
  `FamilyViolenceTemplate.php:18`; y las constancias `resources/js/pages/telework/certificate.tsx:42` y `resources/js/pages/seating/certificate.tsx:42`.
- **Escenario:** el cliente genera su política de prevención de NOM-035 o de teletrabajo, o imprime la constancia, y la presenta en una inspección.
- **Impacto:** documentos con redacción propia de Humetria, sin validar por abogado, firmados por la dirección del cliente.
- **Arreglo:** validación legal de las plantillas y constancias y quitar la marca, o avisar en pantalla que es un borrador a revisar.
- **Estado:** CONFIRMADO que la marca sigue en el código · no se puede saber desde el repo si la revisión ya ocurrió.

### A5. Correos de acceso sin reintentos: un fallo momentáneo de Resend los pierde
- **Dónde:** `config/horizon.php:210` (`tries => 1` por omisión); sin `$tries` propio:
  `app/Modules/Tenancy/Notifications/InvitationEmail.php` (invitación del dueño y de miembros), `app/Notifications/ResetPasswordNotification.php`,
  `app/Notifications/VerifyEmailNotification.php`, `app/Modules/Demos/Notifications/DemoRequested.php`, y otras notificaciones en cola (resúmenes semanales, `CompanyRestricted`,
  `OwnerReplaced`…): 35 clases `ShouldQueue` no declaran `tries`, algunas a propósito (`SendWorkerInvitation`, los envíos por lote con `retryUntil`).
  `ResendApiTransport.php:50-54` lanza excepción ante cualquier respuesta no exitosa o timeout de 15 s.
- **Escenario:** el superadmin da de alta la empresa e invita al dueño; Resend responde 429 o 5xx esa vez.
- **Impacto:** el dueño del primer cliente nunca recibe su invitación; solo queda un `queue.job_failed` que nadie ve si A2 sigue pendiente.
  CLAUDE.md pide `tries=3`, `backoff=[60,300]` para todo job de un solo correo; `tests/Unit/MailJobRetriesTest.php` lo exige solo a una lista
  de Jobs: las notificaciones en cola no están en la lista ni eximidas con razón.
- **Arreglo:** agregar `tries=3` y `backoff` a esas notificaciones (reintentar un correo con token cifrado es seguro: el enlace es el mismo).
- **Estado:** CONFIRMADO.

---

## Medio

### M1. Entregabilidad del correo sin documentar (SPF, DKIM, DMARC, dominio verificado)
- **Dónde:** sin menciones en `docs/operations` (grep `dkim|spf|dmarc`); `config/mail.php:116` (`MAIL_FROM_ADDRESS` por omisión `hello@example.com`).
- **Escenario:** las invitaciones a 300 trabajadores con correo corporativo caen en spam o las rechaza el filtro del cliente.
- **Impacto:** participación baja en la primera campaña; el plazo de NOM-035 corre.
- **Arreglo:** verificar el dominio en Resend con DKIM y SPF, publicar DMARC y hacer un envío de prueba al dominio del cliente antes del lanzamiento.
- **Estado:** VERIFICAR EN PRODUCCIÓN.

### M2. No hay runbook del alta de la primera empresa real ni del arranque de producción desde cero
- **Dónde:** el camino existe en código (`humetria:create-superadmin` en `app/Console/Commands/CreateSuperadmin.php:26`;
  `TenantConsoleController.php:143` → `CreateTenantFromDemo`; `InvitationConsoleController.php:22` → `InviteOwner`;
  `AcceptInvitation`, `ImportEmployees`, campañas). Pero `docs/setup.md` es solo local y `docs/operations/demo.md` solo cubre la empresa demo.
- **Escenario:** el día del alta hay que recordar el orden: crear la empresa desde la solicitud, plan y módulos, invitar al dueño, mínimos
  de grupo, importar empleados, primer centro. O hay que reconstruir producción y nadie recuerda `create-superadmin`, `geoip:update`, llaves VAPID.
- **Impacto:** alta lenta y con olvidos frente al cliente.
- **Arreglo:** una lista de pasos de alta de empresa y otra de arranque de producción en `docs/operations/`.
  `CreateTenant.php:22-31` crea solo la empresa: plan, módulos, límites y activación son pasos aparte de la consola.
- **Estado:** CONFIRMADO que falta el documento. Cada tramo tiene pruebas (`tests/Browser/AcceptInvitationTest.php`, `CampaignsTest.php`,
  `tests/Feature/Organization/EmployeeImportTest.php`, `SeatLimitsTest.php`), pero no encontré una prueba que encadene alta → invitación → importación →
  campaña, ni recorrí el flujo en el navegador: VERIFICAR con una empresa de prueba en producción antes del alta real.

### M6. La empresa pasa sola a solo lectura al día 14 o al vencer «Activa hasta»; activarla es manual
- **Dónde:** `app/Modules/Tenancy/Models/Tenant.php:68` (`TRIAL_DAYS = 14`) y `:78-95` (el estado sale de las fechas);
  `app/Modules/Tenancy/Actions/ActivateTenant.php:23` (única escritura de `active_until`, desde la consola);
  `app/Modules/Tenancy/Enums/TenantStatus.php:39,48` (`TrialEnded` y `Expired` restringen); `SendSurveyInvitations.php` corta envíos si la empresa está detenida.
- **Escenario:** el cliente paga por transferencia, nadie pone la fecha en la consola (o se olvida renovarla al año), y el día 15 su panel
  queda restringido a mitad de la campaña.
- **Impacto:** RH no puede lanzar ni recordar; se ve como una falla del producto.
- **Arreglo:** activar la empresa el mismo día del alta y poner un recordatorio de vencimiento. No revisé si la consola avisa antes de vencer.
- **Estado:** CONFIRMADO el mecanismo · PLAUSIBLE el olvido.

### M3. Un solo VPS concentra app, base, colas y archivos
- **Dónde:** `compose.production.yaml:10-16` (Postgres como servicio de Dokploy en el mismo servidor, volúmenes locales).
- **Escenario:** falla del proveedor o disco lleno (archivos + logs + WAL en el mismo disco).
- **Impacto:** caída total; la recuperación depende de C1–C3.
- **Arreglo:** alerta de disco y de memoria del VPS, y respaldos fuera del servidor.
- **Estado:** PLAUSIBLE · VERIFICAR EN PRODUCCIÓN (tamaño del VPS, monitoreo).

### M4. `latest` + `pull_policy: always`: un reinicio puede desplegar una versión que nadie decidió
- **Dónde:** `compose.production.yaml:26-27`; `deploy.yml:84-89` (sin el secreto del webhook la imagen se publica pero no se despliega).
- **Escenario:** el webhook falla o no está; días después se reinicia el servicio en Dokploy y entra el `latest` acumulado, con sus migraciones.
- **Impacto:** despliegue sorpresa en horario de trabajo.
- **Arreglo:** fijar `HUMETRIA_TAG=sha-…` en producción y avanzarla a propósito.
- **Estado:** PLAUSIBLE.

### M5. El modo mantenimiento de Laravel no cruza contenedores
- **Dónde:** `config/app.php:162` (`driver => file`); `storage/framework` no está en el volumen compartido (`compose.production.yaml:33` monta solo `storage/app`).
- **Escenario:** se ejecuta `artisan down` en `web` para una restauración; `horizon` y `scheduler` siguen escribiendo en la base. El módulo
  `Announcements` tiene su propio modo mantenimiento (`Models/MaintenancePeriod.php`), que es un aviso de la app, no detiene colas ni scheduler (no lo leí a fondo).
- **Impacto:** datos que cambian durante una restauración o una migración manual.
- **Arreglo:** documentar en el runbook de restauración que se detienen `horizon` y `scheduler` a mano.
- **Estado:** CONFIRMADO en la configuración · PLAUSIBLE el escenario.

---

## Bajo

### B1. `pwa.md` afirma que las migraciones nunca borran columnas, y una sí lo hace
- **Dónde:** `docs/operations/pwa.md:138` frente a `database/migrations/2027_01_25_100000_drop_position_from_seat_reports.php:20`.
- **Impacto:** el rollback por imagen se da por seguro cuando no siempre lo es. **Arreglo:** corregir la frase y revisar cada migración destructiva antes de fusionar. CONFIRMADO.

### B2. Los nombres de las migraciones van adelantados (hasta `2027_02_16`)
- **Dónde:** `database/migrations/` (285 archivos; hoy es 2026-11-30).
- **Impacto:** una migración creada hoy con `make:migration` se ordena antes que tablas de las que depende y falla en una base nueva (CI, restauración desde cero). **Arreglo:** seguir numerando después de la última. PLAUSIBLE.

### B3. Límites de subida y de ejecución heredados de la imagen base
- **Dónde:** `Dockerfile:69-73` solo fija memoria y buffers; el mayor archivo que valida la app es de 10 MB (`RecordOfferAnswerRequest.php:44`).
- **Impacto:** si el proxy o PHP cortan antes, el usuario ve un 413 sin mensaje. **Arreglo:** fijar `PHP_UPLOAD_MAX_FILE_SIZE`/`PHP_POST_MAX_SIZE` explícitos. VERIFICAR EN PRODUCCIÓN (límites de Traefik y de la imagen).

### B4. Horizon solo define procesos para `production` y `local`
- **Dónde:** `config/horizon.php:244-262`. **Impacto:** un entorno `staging` no procesa colas. **Arreglo:** agregar el entorno si se crea uno. CONFIRMADO.

### B5. Funciones apagadas por bandera que el cliente puede esperar
- **Dónde:** `.env.production.example:96` (`WHATSAPP_ENABLED=false`), `.env.example:240,243` (`WHATSAPP_WORKER_INVITE`, `WHATSAPP_PORTAL_NOTICES` en `false`), `:148` (`ATTENDANCE_QR_BRANDED=false`).
- **Impacto:** si se vendió WhatsApp, hay que confirmar qué está encendido. VERIFICAR EN PRODUCCIÓN.

---

## Lo que revisé y está bien

- Sesiones: base de datos, cifradas, cookie segura (`.env.production.example:39-42`); sobreviven a un despliegue.
- `APP_DEBUG=false`, `URL::forceHttps` y contraseñas estrictas en producción (`AppServiceProvider.php:112-120`).
- Errores 500: página propia con código de soporte (`bootstrap/app.php:137`, `ErrorPage`); `QueryException` y fallos de correo se reportan sin valores (`:68-86`).
- Scheduler: los comandos de negocio con `onOneServer()` y casi todos con `withoutOverlapping()` (no `campaigns:send-digests`), zona horaria explícita, latido cada 5 min (`routes/console.php`).
- Horizon: `SIGTERM` con 120 s de gracia, healthchecks de `web`, `horizon`, `scheduler`, `ssr` y `valkey`; Valkey con `appendonly` y `noeviction`.
- Envío masivo de invitaciones: tope por minuto, reintento por un día y marca de fallidos (`SendSurveyInvitations.php`).
- Contenedor `ssr` aislado, sin secretos ni salida a internet; rollback por etiqueta documentado (`ssr.md:99-110`).
- Rotación documentada de los secretos de Resend y de Meta; `APP_PREVIOUS_KEYS` soportado (`config/app.php:144`).
- Logs de Docker con rotación (`compose.production.yaml:19-23`); PostHog Logs con timeout de 3 s y sin lanzar errores (`PostHogLogs.php:65-69`).
- `TODO`/`FIXME`/`HACK` en `app`, `routes`, `config`, `database` y `resources/js`: solo las 20 marcas `TODO-LEGAL` de A4.
- Rate limits: solo conté que 30 archivos de rutas usan `throttle` (portales, encuestas, denuncias, webhooks, SSO); no revisé sus valores (es de audit-security).
- Datos personales en logs: no revisado a fondo (es de audit-privacy); solo vi la redacción de `QueryException` y de correo en `bootstrap/app.php`.

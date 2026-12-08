# API de la app: registro, entrada e inicio — plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Estado: aprobado el 2026-12-04** (con las nueve recomendaciones, el cambio a `RouteSecurityTest`, la firma con
propósito y la regla de `key_unusable`). Se construye cuando `vicbravodev/humetria#251` esté en `main` (tarea 0).

**Goal:** la app de la persona trabajadora registra su teléfono con una invitación de RH, entra firmando un reto y pinta su inicio.

**Architecture:** rutas `/api/worker/v1` en el módulo `WorkerAccess`, controladores delgados sobre Actions y contratos que ya usa
el portal. La llave del teléfono es una fila de `worker_credentials` (`kind = device`); la sesión es un token de Sanctum cuyo
dueño es esa llave, validado por un middleware propio con las mismas reglas que `WorkerSessionStore`.

**Tech Stack:** Laravel 13, `laravel/sanctum` (aprobado 2026-12-04), Pest 5, Postgres.

**Spec:** contrato `docs/api/registro-e-inicio.md` (manda); diseño `docs/superpowers/specs/2026-12-03-worker-native-app-design.md`
(rama local `claude/sharp-chatterjee-38de35`; traerlo a esta rama en la tarea 0); norma `docs/normas/jornada/criterios.md` 5.1 y 5.3.

## Global Constraints

- Las reglas de `CLAUDE.md`: TDD, PHPStan `max` sin supresiones, identificadores en inglés, textos es-MX.
- Única dependencia nueva: `laravel/sanctum`.
- Reto de invitación 300 s; reto de entrada 60 s (`worker_access.webauthn.challenge_seconds`); sesión 30 min sin uso y 8 h;
  prueba reciente 5 min (los valores de `config/worker_access.php`).
- Mensaje firmado: ASCII `register:` o `session:` + los 32 bytes del reto. Toda respuesta: `Cache-Control: no-store, private`.
- Respuestas y cuerpos en camelCase, como el contrato. Errores: `{"code": "…"}`.
- El parámetro de ruta se llama `tenant`: `ResolveWorkerTenant` lee `route('tenant')` y `RouteSecurityTest` solo exime ese nombre.
- Pila de la API (sin grupo `web`): `AssignRequestId` (sin él, logs y bitácora salen sin `request_id`), `RequireAppVersion`,
  el limitador de la ruta y, donde hay `{tenant}`, `ResolveWorkerTenant`, `RequireAppSession` y `RequireAppProof` en ese orden.
- Nunca en logs ni bitácora: token de invitación, llave pública, reto, firma, token de sesión, `externalUrl`. Los ids de
  registros (`key_id`, `employee_id`) sí, como hoy en el portal.
- Toda migración compatible hacia atrás. Ninguna pantalla nueva ni cambio de UI (si aparece uno: primero el lienzo).
- Fuera de alcance: marcar, acuerdo (su texto nuevo se publica en la etapa de asistencia), sin conexión, push, enlaces asociados.
- Mientras se trabaja, solo los tests de la tarea. Un commit por comportamiento, sin atribución a Claude.

## Review Focus

1. Respuesta de registro perdida: entrar con el mismo `deviceKeyId` funciona; repetir el registro con el enlace gastado da 410 sin crear nada (tarea 4).
2. Dos registros a la vez con el mismo enlace, o con dos enlaces de la misma persona: queda un solo teléfono activo, sin 500 (tareas 2 y 4).
3. Persona con teléfono en la app y sin passkey que abre el portal: la página responde, no puede firmar con passkey y el código por correo no la reemplaza (tarea 1).
4. Reemitir justo después de registrar (mismo segundo): la sesión muere (tarea 7).
5. Una sección que falla o que lee la sesión web: el inicio de la API responde 200 sin ella (tarea 6).

## Archivos

| Archivo | Responsabilidad |
|---|---|
| `routes/worker-api.php` (+ `bootstrap/app.php`) | las siete rutas, nombres `worker.api.*`, sin grupo `web`; la empresa es `companies/{tenant:slug}` |
| `database/migrations/2027_03_01_100000_add_device_kind_to_worker_credentials.php` | `kind`, `platform`, un teléfono activo, motivos nuevos |
| `database/migrations/2027_03_01_110000_create_personal_access_tokens_table.php` | la de Sanctum con `uuidMorphs` |
| `app/Modules/WorkerAccess/Enums/{KeyKind,PhonePlatform}.php` | |
| `…/Actions/{RegisterAppPhone,RemoveAppPhone}.php` | casos de uso |
| `…/Support/{AppChallenges,AppInvitations,AppSessions,AppSession,AppPerson,AppCompany}.php` | retos, resolver invitación, sesiones, objetos comunes |
| `…/Http/Middleware/{RequireAppVersion,RequireAppSession,RequireAppProof}.php` | |
| `…/Http/Controllers/Api/{Invitation,Registration,Session,Device,Home}Controller.php` | delgados |
| `…/Http/Requests/Api/*.php` | validación; `authorize()` verdadero solo en las cuatro rutas sin sesión |
| `…/Exceptions/WorkerApiError.php` | `code` + estado HTTP |
| `…/Notifications/AppPhoneRegistered.php` | aviso con «No fui yo» |
| Modifica: `KeyAllowance`, `WebAuthnCeremony`, `WorkerCredential`, `WorkerDay`, `WorkerSectionLink`, `PunchWorkerDay`, cinco `*WorkerSection`, `RedactSensitiveData`, `WorkerAccessServiceProvider`, `config/{worker_access,sanctum,cors}.php`, `.env.example` | |
| Tests: `tests/Feature/WorkerAccess/Api/*`, `tests/Feature/RouteSecurityTest.php` | |

---

### Task 0: Base

- [ ] Esperar a que `vicbravodev/humetria#251` (Asistencia) esté en `main` y hacer rebase: toca `criterios.md` (v0.13–0.14),
  `CurrentAgreement`, `RevokeOnDeactivation`, `RedactSensitiveData` y `RouteSecurityTest`. Al resolver `criterios.md` se
  conservan ambos: sus párrafos de la tableta y los de la llave del teléfono, versión 0.15.
- [ ] `composer worktree:setup`; traer el diseño: `git checkout claude/sharp-chatterjee-38de35 -- docs/superpowers/specs/2026-12-03-worker-native-app-design.md`.
- [ ] `php artisan test --compact --filter=RegulationSearchTool` en verde. Commit de norma, diseño, contrato y plan.

### Task 1: La llave del teléfono en `worker_credentials`

**Produces:** `KeyKind::{Passkey,Device}` (`passkey`,`device`), `PhonePlatform::{Ios,Android}`; `WorkerCredential::$kind`, `$platform`;
factory state `->appPhone()`; `WorkerCredentials::hasPasskey(string $employeeId): bool` en el contrato. `countsByEmployee`
sigue contando **toda** llave (lo usan `IssueAccessLink`, `InviteCenter`, `SendWorkerInvitation`, «Accesos» y
`SetupProgress`, que preguntan si la persona ya tiene acceso). Quien pregunta si puede **firmar en el portal** pasa a
`hasPasskey`: `MarkController` (persona recordada del navegador) y `PortalOnboarding` (`hasKey` del acuse del contrato).

Migración: `kind` string(10) `default 'passkey'` con check; `platform` string(10) null; check `(kind = 'device') = (platform is not null)`;
índice único parcial `(tenant_id, employee_id) where kind = 'device' and revoked_at is null`; `revoked_reason` admite además
`replaced` y `removed` (conserva los actuales). Fila de teléfono: `credential_id = "device:{id}"` (nunca es un id WebAuthn),
`public_key` SPKI, `sign_count` 0, banderas de respaldo falsas.

- [ ] Tests (`AppPhoneKeyTest`):
  - `KeyAllowance::inUse` no cuenta teléfonos: con un teléfono y sin passkey, el portal aún deja registrar la passkey.
  - `KeyAllowance::hasKey` sí: `IssueAccessLink` a quien no tiene correo ni WhatsApp y tiene teléfono da `InvitationOutcome::HAS_KEY`.
  - una aserción WebAuthn y sus opciones nunca usan ni listan una fila `device`.
  - con teléfono y sin passkey: `ProofSteps::mode` es `key` y `SendProofCode` no envía código.
  - la base rechaza dos teléfonos activos de una persona.
  - con solo teléfono: `InviteCenter` y `SendWorkerInvitation` la saltan (`with_key`); `MarkController` la olvida y el acuse
    de contrato del portal ofrece crear la llave (`tests/Feature/Attendance` y `tests/Feature/Onboarding`).
- [ ] Verlos fallar; implementar (filtro `kind = passkey` en `KeyAllowance::inUse/full` y en `WebAuthnCeremony`; `hasKey` sin filtro).
- [ ] `php artisan test --compact tests/Feature/WorkerAccess` en verde; commit.

### Task 2: `RegisterAppPhone`

**Produces:** `RegisterAppPhone::handle(WorkerAccessLink $link, string $deviceKeyId, string $publicKey, PhonePlatform $platform, string $label): ?WorkerCredential`
— `null`, sin cambiar nada, si el enlace ya no se puede gastar; `WorkerApiError('invalid_request', 422)` si `deviceKeyId` ya existe (el enlace queda sin gastar).

Una transacción: candado `pg_advisory_xact_lock(hashtext("worker_credentials:{employee}"))`, `$link->spend()`, revoca el teléfono
activo (`replaced`), crea la fila (`registered_via = issued_link`), bitácora `worker_access.app_phone_registered` (ids). Después:
log del mismo evento y `AppPhoneRegistered` en cola (`rescue`, `tries=3`, `backoff=[60,300]`, `MailBag::ESSENTIAL`) a quien
tenga correo, con la dirección firmada de «No fui yo» que ya usa `RegisterKey`.

Texto: asunto «Se registró un teléfono en su nombre»; líneas «Se registró el teléfono «{label}» el {fecha}. Con él se entra a su
portal en la app.» y «Si no fue usted, anúlelo ahora:»; botón «No fui yo»; cierre «Al anularlo se cierran sus sesiones y
avisamos a Recursos Humanos.»

- [ ] Tests (`RegisterAppPhoneTest`): camino feliz (fila, enlace gastado, bitácora, correo); revoca el teléfono anterior y deja la
  passkey intacta; enlace gastado, vencido o anulado → `null` y nada cambia; `deviceKeyId` repetido → el enlace sigue pendiente;
  fallo de la bitácora deshace todo; sin correo no envía; ni log ni bitácora llevan la llave pública; empresa A no gasta un enlace de B.
- [ ] Fallar, implementar, pasar, commit.

### Task 3: Esqueleto de la API y `POST /invitations/preview`

**Produces:**
- `WorkerApiError(string $errorCode, int $status)`; en `bootstrap/app.php`, para `api/worker/*`: ese error y también validación
  (`invalid_request`), 404 (`not_found`) y throttle (`too_many_requests` con `Retry-After`) salen como `{"code": …}`.
- `RequireAppVersion`: `X-App-Version` ausente, que no sea `n.n.n` o menor que `config('worker_access.app.min_version')`
  (`WORKER_APP_MIN_VERSION`, por omisión `1.0.0`) → `upgrade_required` 426.
- `AppChallenges::issue(string $subject, int $seconds): array{challenge: string, expiresAt: CarbonImmutable}` y
  `::take(string $subject, string $challenge): ?string` (los 32 bytes, una vez; clave de caché con empresa, sujeto y hash).
- `AppInvitations::find(string $token): ?WorkerAccessLink` — solo `issued` pendiente, entra a su empresa
  (`findPendingInAnyCompany`), empresa no bloqueada y persona activa.
- Toda respuesta de `api/worker/*`, también los errores, con `Cache-Control: no-store, private`.
- `AppCompany::of(CompanySummary): array` — el objeto `company` del contrato; colores con `BrandPalette::from($brandColor)`
  (`primary`=`light`, `onPrimary`=`lightForeground`, `soft`=`lightSoft`, y los `dark*`).
- Limitador `worker-api-invitation`: 30/min por dirección, 10/min por hash del token.

- [ ] Tests (`ApiInvitationTest`): 200 con `company` y reto, sin el nombre de la persona en el JSON; no gasta el enlace; 410
  idéntico para usado, vencido, anulado, desconocido, `requested`, baja y empresa bloqueada; sin marca, `logo` y `colors` `null`;
  con marca, los seis colores; 426 en los tres casos y 200 con la versión mínima exacta; 422 sin `token`; 429 con `Retry-After`
  en el intento 11 del mismo token; la respuesta no pone cookies ni `Access-Control-Allow-Origin` (`config/cors.php`, `paths: []`).
- [ ] Test: la respuesta trae `X-Request-Id` y la línea de log de la petición, `request_id`.
- [ ] `RouteSecurityTest`: `worker.api.invitations.preview` en la lista pública con su razón («la app sin sesión muestra la empresa
  de una invitación; el token del cuerpo es la credencial, no se gasta ni nombra a la persona; throttle») y en el conjunto sin sesión ni cookies.
- [ ] `RedactSensitiveData`: añade `publickey`, `devicekeyid`, `externalurl`, `external_url`, con su test en la prueba de redacción.
- [ ] Fallar, implementar, pasar, commit.

### Task 4: Sanctum y `POST /registrations`

**Consumes:** tareas 2 y 3. `RegisterAppPhone` abre la sesión **dentro** de su transacción y pasa a devolver
`?AppRegistration{WorkerCredential key, array session}`: si la sesión falla, el enlace no se gasta (test).
**Produces:** `AppSessions::open(WorkerCredential $key): array{token: string, idleMinutes: int, expiresAt: string}` — borra los
tokens de esa llave y crea uno con `expires_at = now + absolute_hours`; `WorkerCredential` usa `HasApiTokens`;
`AppPerson::of(string $name): array{firstName: string, fullName: string}` (misma regla que `firstName` de
`resources/js/lib/attendance/punch-view.ts`: salta títulos; un nombre que es solo título se queda; con test de cada caso).

- [ ] `composer require laravel/sanctum`. `config/sanctum.php`: `guard => []`, `stateful => []`, sin ruta `sanctum/csrf-cookie`
  (confirmar la llave de configuración en la versión instalada; `RouteSecurityTest` lo exige). Migración propia con
  `uuidMorphs('tokenable')` y `timestampsTz`. Programar `sanctum:prune-expired --hours=24` diario.
- [ ] Tests (`ApiRegistrationTest`, firmando `register:` + reto con una llave P-256 de OpenSSL): 201 con el contrato exacto;
  firma sin prefijo o con `session:` → `signature_invalid`; reto de otro enlace,
  usado o de 301 s → `challenge_expired`; firma ajena → `signature_invalid`; llave RSA o basura → `public_key_invalid`; en esos
  tres el enlace sigue pendiente; enlace gastado → 410; `platform` o `label` fuera de forma y `deviceKeyId` no UUID v4 → 422;
  firmas, reto, llave y token no aparecen en logs.
- [ ] Ruta pública con razón; limitador de la tarea 3. Fallar, implementar, pasar, commit.

### Task 5: Entrada, salida y quitar el teléfono

**Produces:**
- `RequireAppSession` (tras `ResolveWorkerTenant`): `PersonalAccessToken::findToken(bearer)`. Sin token → 401 `session_expired`;
  token vigente cuya llave no es un teléfono de la empresa de la ruta → 404; vencido, más de 30 min sin uso (exactamente 30 vale),
  llave revocada, `created_at <= valid_after` o persona dada de baja → borra el token y 401. Si vale, actualiza `last_used_at`
  y deja `AppSession{WorkerIdentity identity, string keyId, CarbonImmutable provedAt}` en la petición. No usa `auth:sanctum` ni
  pone usuario en la petición.
- `RequireAppProof`: `provedAt + proof.minutes > now`, si no `proof_required` 403.
- `RemoveAppPhone::handle(string $keyId): void` — revoca (`removed`), borra sus tokens, bitácora y log `worker_access.app_phone_removed`.
- Limitadores `worker-api-enter` (300/min dirección, 12/min por hash de `deviceKeyId`) y `worker-api-session` (600/min dirección,
  60/min por hash del bearer).

- [ ] Tests (`ApiSessionTest`): reto igual para llave inexistente, ajena y buena; un solo uso y 61 s → `challenge_expired`; llave
  revocada o de persona de baja con firma buena → `key_unusable`; id desconocido, de otra empresa, firma mala o con prefijo
  `register:` → `signature_invalid`, también para una llave revocada; entrar cierra la sesión
  anterior; «Salir» 204 y la llave sigue sirviendo; quitar a los 5:00 exactos → `proof_required`, antes → 204 y ya no entra;
  token de A en slug de B → 404 por URL y sin cambiar nada; slug desconocido o bloqueado → 404; 30:00 vale, 30:01 no; 8 h; una
  cookie de sesión web no autentica.
- [ ] `RouteSecurityTest`: las siete rutas en el conjunto sin sesión, cookies ni CSRF; `requiresAuthentication` reconoce `RequireAppSession` (cambio de prueba que se aprueba con este plan);
  `sessions.challenge` y `sessions.store` en la lista pública con razón.
- [ ] Fallar, implementar, pasar, commit.

### Task 6: `GET /companies/{slug}/home`

**Produces:** `WorkerDay` gana `string $timezone` y `?array $schedule` (`array{start: string|null, minutes: int}`; `null` en
descanso o sin horario), leído en `PunchWorkerDay` con `ScheduleTimeline` en la fecha local; `WorkerSectionLink` gana
`bool $external = false`, verdadero en las secciones de `Campaigns`, `Engagement` (`SurveyWorkerSection`), `Surveys`,
`Complaints` y `Disclosure` (`CenterWorkerSection`).

- [ ] Tests: `PunchWorkerDay` (horario con y sin hora de entrada, descanso, sin horario, zona del centro); cada una de las cinco
  secciones marca `external`; `ApiHomeTest`: contrato exacto; `at` en ISO UTC desde los milisegundos; `day: null` sin
  asistencia; `externalUrl` solo en las externas y ningún `href`; `pending` 0 cuando es nulo; sección que lanza → se omite;
  las llaves del JSON son exactamente las del contrato (nada de respuestas individuales); `expectsDatabaseQueryCount`; empresa B → 404.
- [ ] Fallar, implementar, pasar (incluye `tests/Feature/WorkerAccess/HomeTest.php` del portal sin cambios), commit.

### Task 7: Lo que cierra el acceso y lo que ve RH

- [ ] Tests (`ApiRevocationTest`, dataset reemitir · «No fui yo» (ruta firmada) · RH revoca · baja): cada uno deja el teléfono
  revocado cuando aplica y su sesión en 401, también si ocurre en el mismo segundo del registro. «Accesos» lista el teléfono con
  su nombre y la persona cuenta en «con llave»; `InviteCenter` la salta; las props no traen llave pública ni `credential_id`.
- [ ] Se espera que pasen sin código nuevo (las Actions ya recorren `worker_credentials`). Si alguno falla, es el bug: corregir
  la Action. Commit.

### Task 8: Documentos y cierre

- [ ] `app/Modules/WorkerAccess/README.md` (la API y las dos clases de llave); `CLAUDE.md` «Rutas» (`worker-api.php`: sin
  cuenta, sin cookies, token en cuerpo, sesión Bearer) y módulo `WorkerAccess`; `WORKER_APP_MIN_VERSION` en `.env.example`,
  `.env.production.example` y `docs/operations/despliegue.md`; contrato: quitar «Nada está construido».
- [ ] Humi: sin cambios. `ModuleCoverageTest` exime a `WorkerAccess` (Humi nunca ve llaves) y los criterios entran solos al buscador.
- [ ] `composer mutate:changed` en verde, una vez. Commit.

## Self-review

Contrato §1 → tareas 3 y 5; §2 → 2, 3, 4; §3 → 5; §4 → 6; §5 → 3–5; §6 → 1, 4, 7. La norma (5.1, 5.3) ya está enmendada; su texto
de acuerdo se publica en la etapa de asistencia.

# Firma por documento (acta de firma) — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Que la persona (y las cuentas de la Comisión) firme cada documento con trazo + llave (o gafete + PIN en la tableta), dejando un acta inalterable, imprimible y verificable por QR.

**Architecture:** Módulo nuevo `Signatures` dueño del flujo «leer → trazar → confirmar» y del acta (tabla de solo inserción).
Los módulos le entregan su documento ya armado por un contrato que implementan (`SignableSource`, etiquetado como
`WorkerSection`) y guardan solo el id del acta. La llave firma un reto que **es** la huella SHA-256 del manifiesto canónico;
el acta guarda la llave pública y la respuesta completa, así se vuelve a verificar aunque la llave se revoque o se borre.

**Tech Stack:** Laravel 13, Pest 4 (Feature, Unit, arch, Browser), Postgres, Inertia + React (TS strictest), Vitest,
web-auth/webauthn-lib 5 y laravel/passkeys (ya instalados), bacon/bacon-qr-code (ya instalado). Sin dependencias nuevas.

**Spec:** `docs/superpowers/specs/2026-12-05-worker-signatures-design.md` (aprobado 2026-12-05). Lienzo:
https://claude.ai/artifact/SxrVjfncqcDTtVviiyvCwB (leer, trazar, firmado, lista de la tableta, acta impresa, verificación).

## Global Constraints

- Un solo PR, entregado completo; cada tarea deja la app en verde. Un commit = un comportamiento (test + código), sin atribución. Sin push ni PR hasta que Victor lo pida.
- TDD estricto (CLAUDE.md, reglas 1–2). Los tests existentes que cambian están **nombrados** en su tarea, con la línea del spec que lo autoriza; ningún otro test se toca.
- Mientras se trabaja: `php artisan test --compact <ruta o --filter>` y `composer test:fast`; Pint y PHPStan (`level: max`, cero supresiones); `npm run check` y `npm run types:check`. Suite completa local solo al final (T15), antes de pedir push.
- Todo test de una clase de `Actions`, `Support`, `Listeners` o `Jobs` declara `mutates(Clase::class)` (`tests/Unit/MutationCoverageTest.php`).
- Código e identificadores en inglés; textos es-MX: el portal y la tableta tratan de «usted», el panel tutea. Textos de UI: los del lienzo.
- Nombres de nivel, exactos: «Firmado con su llave» (llave de la persona o de la cuenta), «Firmado en la tableta» (gafete + PIN + trazo), «Confirmación sin firma» (código, sin acta).
- El trazo guarda **solo coordenadas**: sin presión, velocidad ni tiempos. El acta no guarda dirección IP.
- Nunca prometer «validez igual a la autógrafa»; nada liga un acta con una respuesta anónima (`Responses`, `Engagement`, `Campaigns`, `Surveys`, `Complaints` no usan `Signatures`).
- Logo y color **no entran** en la huella; el acta se imprime con la marca vigente.
- Migraciones con fecha posterior a `2027_02_25_100000` (la última de `main`): usar `2027_02_26_1x0000`.
- Frontend: 300 líneas por archivo, 100 por función, complejidad 10, 3 parámetros; un módulo no importa componentes de otro (el lienzo de firma va en `components/humetria/`, su lógica en `lib/`).
- Toda página Inertia nueva: prueba de humo con `visitPage()`; claro, oscuro y 375 px antes de cerrar la tarea de UI.
- Rutas nuevas del panel: en el mapa de permisos (`tests/Feature/Tenancy/RoutePermissionMapTest.php`, `RoutePermissionCoverageTest.php`); FormRequest con `authorize()`.

## Review Focus

- **Suplantación:** un superadmin que actúa como el dueño no puede firmar con la llave de la cuenta. → T5 (rutas `tenant.signatures.*` en `ForbidWhileImpersonating::protectedRoutes()`).
- **El documento cambia entre «trazar» y «confirmar»** (RH publica otra versión, cambia el contrato): se rechaza con «El documento cambió», no queda acta ni acuse. → T3 (`complete` vuelve a pedir el documento a su fuente y compara la huella del texto).
- **Doble envío de la misma firma** (doble toque, red lenta): un solo acta. → T3 (pendiente de un solo uso) y T2 (reto consumido una vez).
- **Persona con llave que intenta la ruta vieja de un toque:** se rechaza; solo quien no tiene llave confirma sin firma. → T8 (middleware `worker.keyless`, probado en Difusión y reutilizado por los demás).
- **Tableta abandonada a la mitad:** a los 60 s sin uso vuelve al gafete y el boleto ya no sirve. → T7 (Feature: boleto vencido; Browser: la pantalla se cierra sola).

---

### Task 1: Módulo `Signatures` — el acta y su manifiesto

**Files:**
- Create: `app/Modules/Signatures/{Models/Signature.php, Enums/SignatureMethod.php, Enums/EvidenceLevel.php, Data/SignableDocument.php, Data/Signer.php, Data/Stroke.php, Support/Manifest.php, Providers/SignaturesServiceProvider.php, README.md}`
- Create: `database/migrations/2027_02_26_100000_create_signatures_table.php`, `database/factories/Signatures/SignatureFactory.php`
- Modify: `bootstrap/providers.php`, `app/Logging/RedactSensitiveData.php` (llaves `stroke`, `assertion`, `frozen_text`), `tests/Unit/ModuleBoundariesTest.php`, `tests/Feature/TenantScopedModelsTest.php`, `tests/Feature/Demo/DemoDeleteExceptionTest.php`
- Test: `tests/Unit/Signatures/ManifestTest.php`, `tests/Unit/Signatures/StrokeTest.php`, `tests/Feature/Signatures/SignatureStorageTest.php`

**Interfaces:**
- Produces:
  - `enum SignatureMethod: string { WorkerKey = 'worker_key'; AccountKey = 'account_key'; Badge = 'badge'; }` con `level(): EvidenceLevel` y `label(): string`.
  - `enum EvidenceLevel: string { Strong = 'strong'; Medium = 'medium'; }`
  - `final readonly class SignableDocument(string $kind, string $reference, string $title, string $text, ?string $fileSha256, bool $withStroke, bool $onTablet, ?string $unsignedUrl, string $returnUrl, array $answer = [])` — `kind` lleva el prefijo del módulo (`disclosure.policy`); `module(): string` es lo anterior al punto. `$answer` (`array<string, scalar>`) es lo que el firmante eligió y ya validó la fuente (recibe/rechaza y motivo, confirma/objeta): va dentro de `text`, así que la huella lo cubre.
  - `final readonly class Signer` con `static person(string $employeeId): self`, `static account(int $userId): self`, `?string $employeeId`, `?int $userId`.
  - `final readonly class Stroke` con `static fromInput(mixed $input): ?Stroke`, `toArray(): array{w:int,h:int,strokes:list<list<array{int,int}>>}`, `sha256(): string` (hex).
  - `Manifest::hash(string $tenantId, Signer $signer, string $signerName, SignableDocument $document, ?Stroke $stroke, string $signatureId): string` — 32 bytes crudos; `Manifest::hex(...)` igual en hex.
  - Modelo `Signature` (UUID **v4**: `newUniqueId()` con `Str::uuid()`, nunca v7), `BelongsToCurrentTenant`, `text` con cast `encrypted`, `stroke`/`assertion` `array`.

**Decisiones fijas:**
- Manifiesto canónico = `json_encode` con `JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR` de, en este orden: `['v' => 1, 'tenant' => …, 'signer' => ['type' => 'person'|'account', 'id' => …, 'name' => …], 'document' => ['kind', 'reference', 'title', 'text_sha256', 'file_sha256'], 'stroke_sha256' => ?string, 'nonce' => signatureId]`. El texto se normaliza `\r\n` → `\n` antes de su huella.
- Trazo: caja 1000 × 400, enteros; de 1 a 40 trazos, cada uno de 2 a 500 puntos, máximo 4 000 puntos en total, cada punto dentro de la caja. Cualquier otra cosa → `null`.
- Tabla `signatures`: `id uuid pk`, `tenant_id` (FK, restrict), `signer_employee_id uuid null`, `signer_user_id bigint null` (check: exactamente uno), `signer_name varchar(160)`, `kind varchar(60)`, `reference varchar(80)`, `title varchar(200)`, `text text` (cifrado), `file_sha256 char(64) null`, `stroke jsonb null`, `stroke_sha256 char(64) null`, `manifest_sha256 char(64)`, `method varchar(20)` (check con los valores del enum), `key_credential_id varchar null`, `key_public_key text null`, `key_user_handle varchar null`, `assertion jsonb null`, `badge_id uuid null` (check: `badge` ⇔ `badge_id` sin `assertion`; llave ⇔ `assertion` y `key_public_key`), `verification_code varchar(24) unique`, `signed_at timestamptz`. Índice `(tenant_id, kind, reference)`. Sin `updated_at`, sin IP. Trigger de solo inserción con la exención de la empresa demo, copiado de `2027_02_01_100300_create_survey_responses_tables.php:58-79`.

- [ ] **Step 1: Tests que fallan**
  - `ManifestTest`: «the same inputs give the same hash» (32 bytes); «any field changes the hash» (dataset: tenant, signer id, name, kind, reference, title, texto, file hash, trazo, nonce); «a CRLF text hashes as its LF form»; «the brand never enters the manifest» (no hay parámetro de marca: `expect(Manifest::hex(...))->toBe(<valor fijo calculado en el test>)`).
  - `StrokeTest`: dataset de bordes → `null`: vacío, 41 trazos, un trazo de 1 punto, 501 puntos, 4 001 en total, punto `[1001, 0]`, flotante, cadena; uno válido conserva `toArray()` idéntico; `sha256()` estable.
  - `SignatureStorageTest`: «a signature cannot be updated, deleted nor truncated» (`QueryException`, en savepoint como `DemoDeleteExceptionTest`); «the demo company's signature may be deleted»; «its id is a random UUID v4» (`Str::isUuid($id)` y `$id[14] === '4'`); «its text is encrypted at rest» (`DB::table('signatures')->value('text')` no contiene el texto); «company A does not read B's signatures».
  - `ModuleBoundariesTest`: cinco reglas de un solo destino: `arch('Responses does not use Signatures')->expect('App\Modules\Responses')->not->toUse('App\Modules\Signatures')`, y lo mismo para `Engagement`, `Campaigns`, `Surveys`, `Complaints`.
  - `RedactSensitiveDataTest` (el existente en `tests/Unit`): un registro con `stroke`, `assertion` y `frozen_text` sale `[redacted]`.
- [ ] **Step 2:** `php artisan test --compact tests/Unit/Signatures tests/Feature/Signatures tests/Unit/ModuleBoundariesTest.php` → FAIL (clases y tabla inexistentes).
- [ ] **Step 3:** Implementar lo de **Files** con las decisiones de arriba; registrar `Signature` en `TenantScopedModelsTest` y su factory en `DemoDeleteExceptionTest`.
- [ ] **Step 4:** Mismo comando → PASS; Pint y PHPStan limpios.
- [ ] **Step 5:** `git commit -m "Firmas: el acta de solo inserción y su manifiesto canónico"`

### Task 2: `WorkerAccess` firma en línea un reto armado por quien llama

**Files:**
- Modify: `app/Modules/WorkerAccess/Contracts/WorkerSignatures.php`, `Support/CeremonySignatures.php`, `Support/WebAuthnCeremony.php`
- Create: `app/Modules/WorkerAccess/Data/BoundSignature.php`
- Test: `tests/Feature/WorkerAccess/WorkerSignaturesTest.php` (nuevo `describe('bound challenge')`)

**Interfaces:**
- Produces:
  - `WorkerSignatures::boundOptions(string $context, string $challenge): array` — `$challenge` son los 32 bytes crudos; lo recuerda 60 s bajo `bound:{$context}` (mismo `remember` y misma caché que `assertionOptions`).
  - `WorkerSignatures::verifyBound(string $context, string $challenge, array $response): ?BoundSignature` — exige que el reto de `clientDataJSON` sea exactamente `$challenge`, lo consume una vez (`consume`), y luego todo lo de `verifyAssertion` (llave no revocada, persona activa, contador, último uso).
  - `final readonly class BoundSignature(string $credentialId, string $employeeId, string $publicKey /* base64url COSE */, string $userHandle)`.
- [ ] **Step 1: Tests que fallan** (con `SoftAuthenticator` y `challenge:` fijo): «signs the challenge the caller built and returns the key's public key» (`publicKey` = el `public_key` guardado); «refuses an answer to another challenge in the same context»; «refuses the same answer twice»; «refuses after 60 seconds» (`travel(61)->seconds()`); «refuses a revoked key»; «refuses a person who left»; «refuses a challenge given in another context»; «answers null, never an exception, for garbage».
- [ ] **Step 2:** `php artisan test --compact tests/Feature/WorkerAccess/WorkerSignaturesTest.php` → FAIL (método no existe).
- [ ] **Step 3:** Implementar reutilizando `remember`, `consume` y el cuerpo de `verifyAssertion` (extraer su transacción a un privado que reciba el reto ya consumido; `verifyAssertion` sigue igual por fuera).
- [ ] **Step 4:** Mismo comando → PASS (los tests viejos del archivo, intactos).
- [ ] **Step 5:** `git commit -m "Acceso: la llave firma en línea un reto armado por el módulo que pide la firma"`

### Task 3: Firmar y volver a verificar (llave de la persona)

**Files:**
- Create: `app/Modules/Signatures/Contracts/{DocumentSignatures.php, SignableSource.php, SignatureRecords.php}`, `Data/{PendingSignature.php, SignatureResult.php, SignatureSummary.php}`, `Support/{Signing.php, PendingStore.php, StoredAssertion.php, IgnoreCounter.php, SignatureFolio.php}`
- Test: `tests/Feature/Signatures/WorkerKeySigningTest.php`, `tests/Feature/Signatures/ReverifyTest.php`, `tests/Support/FakeSignableSource.php`

**Interfaces:**
- Consumes: T1 (`Manifest`, `Signature`, `Stroke`, `Signer`, `SignableDocument`), T2 (`boundOptions`, `verifyBound`).
- Produces:
  - `interface SignableSource { const TAG = 'signatures.sources'; kinds(): list<string>; find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument; signed(SignableDocument $document, Signer $signer, string $signatureId): bool; pendingFor(Signer $signer): list<SignableDocument>; pendingCount(): int; ability(): string; }` — `find` también autoriza: un documento que no se le pidió a ese firmante, o una respuesta inválida, es `null` (404/422). `signed` registra el acuse del módulo con el id del acta (corre dentro de la transacción del acta; `false` = el documento ya no está vigente). `ability()` es el permiso con que RH imprime actas ajenas: Difusión `manage-disclosure`, Teletrabajo `manage-telework`, Ley Silla `manage-seating`, Vacaciones `manage-vacations`, Ingreso `view-onboarding`, Asistencia `manage-attendance`.
  - Los controladores genéricos (T5, T7) pasan como `$apply` `fn (string $id): bool => $source->signed($document, $signer, $id)`; los flujos en línea de Asistencia (T13) usan el mismo `complete` con su fuente.
  - `interface DocumentSignatures`:
    - `beginWithWorkerKey(SignableDocument $document, string $employeeId, ?Stroke $stroke): PendingSignature` — `PendingSignature(string $id, array $options)`; congela documento, nombre de ese momento (`Organization\Contracts\Roster`) y trazo en caché 60 s.
    - `complete(string $pendingId, array $response, Closure $apply): SignatureResult` — `$apply(string $signatureId): bool` corre **en la misma transacción** que el insert; `false` revierte. `SignatureResult(string $status /* 'signed'|'unverified'|'changed' */, ?string $signatureId)`.
  - `interface SignatureRecords { summaries(list<string> $ids): array<string, SignatureSummary>; }` — implementación `Support/EloquentSignatureRecords`. — `SignatureSummary(string $id, string $folio, string $signerName, string $signedAt /* d/m/Y H:i, hora de México */, string $levelLabel, string $verificationCode)`.
  - `StoredAssertion::holds(Signature $signature): bool` — recalcula el manifiesto desde las columnas; para llave valida la respuesta guardada contra `key_public_key` y el reto = huella, con `IgnoreCounter` y `backupEligible: null`; para gafete, solo la huella.
  - `SignatureFolio::of(Signature $s): string` = `PrintedDocument::folio('ACT', $s->id, $s->signed_at)`.

**Decisiones fijas:** el reto se pide **después** del trazo (la huella lo incluye). `complete` vuelve a llamar `find()` de la fuente con el mismo firmante y la misma `answer` (guardada en el pendiente) y compara `text_sha256`/`file_sha256`: distinto → `changed`. La firma debe ser de la misma persona que `beginWithWorkerKey` recibió, si no → `unverified`. Log `signatures.recorded` con `signature_id`, `kind`, `method` (nunca texto, trazo ni respuesta). El código de verificación: 24 caracteres de `[a-z0-9]` aleatorios.

- [ ] **Step 1: Tests que fallan** (fuente falsa registrada con el tag):
  - `WorkerKeySigningTest`: «records an acta whose challenge is the manifest hash» (`clientDataJSON.challenge` = `Manifest::hash(...)`; columnas guardadas; `signatures.recorded` en el log sin `text`); «a signature over another hash is refused» (`SoftAuthenticator::get(..., challenge: random_bytes(32))` → `unverified`, 0 filas); «another person's key is refused»; «the same pending twice records one acta»; «a document that changed in between is refused and nothing is written» (`changed`); «apply returning false leaves no acta»; «a key signature without a stroke («No puedo trazar») records the acta with `stroke` null»; «a stroke on a document without stroke (`withStroke` false) is refused»; «the answer is part of the signed text» (otra `answer` en `complete` → `changed`).
  - `ReverifyTest`: «verifies after the key is revoked»; «verifies after the key row is deleted»; «does not verify when the stored text changes» (cambiar el texto con el trigger deshabilitado dentro del test → `false`); «a badge acta verifies its hash only».
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Signatures` → FAIL.
- [ ] **Step 3:** Implementar; `Signing` es la implementación de `DocumentSignatures`, enlazada en el provider. `SignatureFolio` y `StoredAssertion` también responden a `SignatureRecords`.
- [ ] **Step 4:** Mismo comando → PASS.
- [ ] **Step 5:** `git commit -m "Firmas: el acta con llave de la persona, que vuelve a verificar aunque la llave se revoque"`

### Task 4: Llave de la cuenta y gafete

**Files:**
- Create: `app/Modules/Signatures/Support/AccountKeys.php`
- Modify: `Contracts/DocumentSignatures.php`, `Support/Signing.php`
- Test: `tests/Feature/Signatures/AccountKeySigningTest.php`, `tests/Feature/Signatures/BadgeSigningTest.php`

**Interfaces:**
- Produces:
  - `DocumentSignatures::beginWithAccountKey(SignableDocument $document, int $userId, ?Stroke $stroke): ?PendingSignature` — `null` si la cuenta no tiene llave (la contraseña no basta).
  - `DocumentSignatures::signWithBadge(SignableDocument $document, string $badgeId, string $employeeId, Stroke $stroke, Closure $apply): SignatureResult` — sin reto (el PIN ya lo verificó la tableta).
  - `AccountKeys::options(User $user, string $challenge): array` y `AccountKeys::verify(User $user, array $options, array $response): ?BoundSignature`.

**Verificado en vendor:** `Laravel\Passkeys\Actions\VerifyPasskey::__invoke(PublicKeyCredential, PublicKeyCredentialRequestOptions, ?PasskeyUser)` recibe las opciones de quien llama (`vendor/laravel/passkeys/src/Actions/VerifyPasskey.php:26-30`), así que el reto puede ser la huella. Opciones: `PublicKeyCredentialRequestOptions::create(challenge: $challenge, rpId: Passkeys::relyingPartyId(), allowCredentials: (new GenerateVerificationOptions)->allowCredentials($user), userVerification: REQUIRED, timeout: Passkeys::timeout())`; se guardan con `WebAuthn::toJson()` en el pendiente y se leen con `WebAuthn::fromJson()`. La llave pública y el user handle salen de `$passkey->credential` (`credentialPublicKey`, `userHandle`). La fila `passkeys` se borra en cascada con la cuenta: por eso el acta copia la llave. Ninguna escucha de `PasskeyVerified` en la app (verificado).

- [ ] **Step 1: Tests que fallan:** «an account key signs the manifest hash and the acta keeps a copy of its public key»; «an account without a passkey cannot begin» (`null`); «another user's passkey is refused»; «verifies after the user's passkey is deleted»; «a badge acta is Medium and keeps the badge id, no assertion»; «a badge acta whose document changed in between is refused» (`changed`). (El trazo obligatorio de la tableta lo fija el tipo `Stroke` no nulo; el trazo inválido se prueba en T7.)
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Signatures` → FAIL.
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** → PASS.
- [ ] **Step 5:** `git commit -m "Firmas: firmar con la llave de la cuenta y con gafete y PIN"`

### Task 5: Las páginas de firma (portal y panel) y el lienzo de trazo

**Files:**
- Create: `routes/signatures-portal.php` (desde `routes/web.php`), `routes/signatures.php` (desde `routes/company.php`); `app/Modules/Signatures/Http/Controllers/{PortalSignController.php, PanelSignController.php}`, `Http/Requests/{PortalSignRequest.php, PanelSignRequest.php}`, `Support/SignPages.php`
- Create: `resources/js/lib/signature-stroke.ts`, `resources/js/components/humetria/{signature-pad.tsx, sign-steps.tsx}`, `resources/js/hooks/use-document-signature.ts`, `resources/js/components/signatures/*`, `resources/js/pages/signatures/{portal-sign.tsx, panel-sign.tsx}`
- Modify: `app/Http/Middleware/ForbidWhileImpersonating.php`, `resources/js/lib/session-recording.ts` (`'signatures/'` en `UNRECORDED`), `lang/es/validation.php`
- Test: `tests/Feature/Signatures/PortalSignTest.php`, `tests/Feature/Signatures/PanelSignTest.php`, `tests/js/lib/signature-stroke.test.ts`, `tests/Browser/SignaturesTest.php`

**Interfaces:**
- Consumes: T3, T4; `WorkerAccess\Contracts\WorkerSession`, `WorkerCredentials::countsByEmployee`.
- Produces (rutas):
  - Portal (`ResolveWorkerTenant`, `RequireWorkerSession`, throttle `portal-views`/`portal-actions`): `GET me/{tenant:slug}/sign/{kind}/{reference}` → `signatures.portal.show`; `POST …/options` → `signatures.portal.options` (cuerpo: `stroke` nulo o válido y `answer` opcional) → `{pending, options}`; `POST …` → `signatures.portal.store` (cuerpo: `pending`, `credential`) → `{redirect}`; `GET me/{tenant:slug}/actas/{signature}/print` → `signatures.portal.print`.
  - Panel: los mismos tres con `admin/{tenant:slug}/sign/{kind}/{reference}` → `tenant.signatures.show|options|store`, y `admin/{tenant:slug}/actas/{signature}/print` → `tenant.signatures.print`.
  - `signature-stroke.ts`: `normalizeStroke(points: Point[][], box: {width: number; height: number}): StrokeInput | null` con las mismas reglas que `Stroke::fromInput` (1000 × 400, límites de T1); `isBlank(stroke): boolean`.
  - `SignaturePad` (`components/humetria`): canvas nativo con `pointer events`; captura solo `x,y`; «Borrar»; accesible por teclado («No puedo trazar»).
  - `use-document-signature.ts`: `useDocumentSignature(urls: {options: string; store: string})` → `{sign(stroke: StrokeInput | null): Promise<…>, state}` sobre `lib/webauthn.ts` (`requestOptions`, `assertionPayload`).

**Decisiones fijas:**
- Al firmar, la misma página muestra «Firmado» (lienzo, pantalla 3) con fecha, método, folio, «Ver mi acta» y la vuelta a `returnUrl`; `store` redirige a `signatures.portal.show` / `tenant.signatures.show`, que con acta vigente pinta ese estado.
- La página muestra el texto completo, luego el lienzo, luego «Confirmar con su llave». «No puedo trazar» firma sin trazo y el acta lo dice («Sin trazo: firmó solo con su llave»).
- Si la persona no tiene llave en uso: no hay lienzo; se muestra «Confirmación sin firma» (si `unsignedUrl` no es `null`) y la invitación a crear su llave; con `unsignedUrl` `null` (contrato, acuerdo) solo la invitación.
- Panel: una cuenta sin llave ve «Crea tu llave en Seguridad» (enlace a `security.edit`) y nada más.
- `tenant.signatures.*` entran en `ForbidWhileImpersonating::protectedRoutes()`: quien suplanta nunca firma.
- Impresión del acta: Blade con `x-print.document` y `PrintedDocument::sheet('ACT', $entry, $title, $user)`, con `folio`/`running` reemplazados por el folio estable del acta; muestra documento (texto congelado o datos del archivo y su huella), trazo como SVG en línea (o «Sin trazo»), nombre, fecha en hora de México, método y nivel, huella, folio y QR (T6). Panel: el propio firmante o `Gate::allows($source->ability())`, y `RecordAudit('signatures.printed')`; portal: solo un acta propia, si no 404.
- Permisos: las rutas `tenant.signatures.show|options|store` no tienen un permiso fijo (la fuente decide quién firma, como la Comisión), así que entran en la lista de exentas de `tests/Feature/Tenancy/RoutePermissionCoverageTest.php:67-75` junto a Pendientes, con su razón en el nombre del test; `tenant.signatures.print` tampoco (firmante o `ability()` de la fuente). Es el único test existente que T5 edita, y lo autoriza §7 (firman integrantes de la Comisión con cuenta, sin permiso de RH).

- [ ] **Step 1: Tests que fallan:**
  - Vitest `signature-stroke.test.ts`: bordes de T1 (vacío, 41 trazos, 501 puntos, fuera de caja) → `null`; escala correcta de 500 × 200 px a la caja; nunca devuelve tiempos ni presión (`Object.keys` de cada punto).
  - `PortalSignTest` (fuente falsa): «shows the document and the pad to a person with a key»; «offers the unsigned confirmation only to a person without a key»; «never offers it when the document requires a signature»; «a document not asked of the person is a 404»; «another company's reference is a 404»; «signs end to end and redirects to the document's return url» (con `SoftAuthenticator`); «refuses an invalid stroke with 422»; «prints only the person's own acta»; «the page props carry no other person's data».
  - `PanelSignTest`: «a member without a passkey is sent to create one»; «signs with the account key»; «refused while impersonating» (403 de `ForbidWhileImpersonating`); «prints the acta only with the source's ability and audits it» (`audit_entries` con `signatures.printed`).
  - `FormRequestAuthorizationTest`, `RouteSecurityTest`, `RoutePermissionCoverageTest`: las rutas nuevas aparecen donde esos tests lo exigen.
  - Vitest `tests/js/lib/session-recording.test.ts`: `signatures/portal-sign`, `signatures/panel-sign`, `signatures/tablet` y `signatures/verify` no se graban.
  - Browser `SignaturesTest`: `visitPage('signatures/portal-sign', …)` y `visitPage('signatures/panel-sign', …)` (sin errores de JS ni CSP, `accessible()`), claro/oscuro, 375 px.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Signatures && npx vitest run tests/js/lib/signature-stroke.test.ts` → FAIL.
- [ ] **Step 3:** Implementar partiendo de la pantalla más parecida (`pages/worker-access/*` en el portal, `pages/telework/*` en el panel) y del lienzo; marca de la empresa con `CompanyMark`/`BrandPalette` como el resto del portal; sello «hecho con humetría» como imagen.
- [ ] **Step 4:** → PASS; `npm run build && composer test:browser -- --filter=SignaturesTest` → PASS.
- [ ] **Step 5:** commits separados: `"Firmas: lienzo de trazo con solo coordenadas"`, `"Firmas: firmar un documento desde el portal"`, `"Firmas: firmar desde el panel con la llave de la cuenta"`, `"Firmas: el acta imprimible"`.

### Task 6: Verificación pública por QR

**Files:**
- Create: `routes/signatures-public.php` (desde `routes/web.php`), `app/Modules/Signatures/Http/Controllers/VerificationController.php`, `Support/VerificationQr.php`, `Support/AbbreviatedName.php`, `resources/js/pages/signatures/verify.tsx`
- Modify: el Blade del acta (QR), `app/Modules/Signatures/Providers/SignaturesServiceProvider.php` (limiter `signatures-verify`: 30/min por dirección), `tests/Feature/RouteSecurityTest.php` (lista pública, con razón)
- Test: `tests/Feature/Signatures/VerificationTest.php`, `tests/Unit/Signatures/AbbreviatedNameTest.php`, `tests/Browser/SignaturesTest.php`

**Interfaces:**
- Produces: `GET v/{code}` → `signatures.verify`, sin sesión ni cookies (mismo grupo `withoutMiddleware` que `routes/complaints-public.php:14-25`); `AbbreviatedName::of(string $name): string` («Juana Pérez Ruiz» → «J. P. R.»); `VerificationQr::dataUri(string $url): string` (bacon, SVG plano; una línea, sin reusar `Attendance\Support\QrImage`, que es interno).
- [ ] **Step 1: Tests que fallan:** «shows company, document kind, date, method, hash, whether it verifies and the abbreviated name»; «never shows the text, the stroke nor the full name» (`assertDontSee` del texto centinela «Política secreta 7», del nombre completo y de `stroke`); «an unknown code gets the same neutral 404»; «is throttled» (31.ª petición → 429); «sends noindex» (`X-Robots-Tag`); «says it does not verify when the stored assertion does not hold»; `AbbreviatedNameTest` (solo cuentan las palabras con mayúscula inicial): «Juana Pérez Ruiz» → «J. P. R.»; «Víctor de la Peña» → «V. P.»; «Ángel» → «Á.»; espacios dobles y extremos se ignoran; cadena vacía → «».
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Signatures/VerificationTest.php tests/Unit/Signatures` → FAIL.
- [ ] **Step 3:** Implementar; la búsqueda es `Signature::query()->withoutGlobalScope('tenant')->where('verification_code', $code)->first()` (precedente: `Tenancy/Support/EloquentCompanyChannels.php:21`) y luego `Companies::enter($signature->tenant_id)` para la marca; código único en toda la tabla. La página lleva la marca de la empresa y el sello de Humetría con enlace. Agregar `'signatures.verify'` a `publicRouteNames()` con la razón «el código aleatorio del acta impresa; muestra solo empresa, tipo, fecha, método, huella y nombre abreviado; nunca texto ni trazo; throttled por dirección».
- [ ] **Step 4:** → PASS; humo de `signatures/verify` en el Browser.
- [ ] **Step 5:** `git commit -m "Firmas: la página pública que verifica un acta por su QR"`

### Task 7: Tableta del centro — «Documentos por firmar»

**Files:**
- Create: `app/Modules/Attendance/Contracts/PairedScreens.php`, `app/Modules/Attendance/Data/PairedScreen.php`, `app/Modules/Attendance/Support/CookiePairedScreens.php`
- Create: rutas en `routes/signatures-tablet.php` (desde `routes/web.php`), `app/Modules/Signatures/Http/Controllers/TabletController.php`, `Http/Requests/{TabletIdentifyRequest.php, TabletStepRequest.php}`, `Support/TabletTicket.php`, `resources/js/pages/signatures/tablet.tsx`, `resources/js/components/signatures/tablet-*.tsx`, `resources/js/lib/signatures/tablet-idle.ts`
- Modify: la pantalla del kiosco (`resources/js/components/attendance/kiosk-*.tsx`): botón «Documentos por firmar» a `signatures.tablet.show`
- Test: `tests/Feature/Attendance/PairedScreensTest.php`, `tests/Feature/Signatures/TabletTest.php`, `tests/js/lib/signatures/tablet-idle.test.ts`, `tests/Browser/SignaturesTabletTest.php`

**Interfaces:**
- Produces:
  - `interface PairedScreens { current(Request $request): ?PairedScreen; }`, `PairedScreen(string $kioskId, string $workCenterId)` — `null` sin la cookie `KioskController::COOKIE`, pantalla revocada, sin `may_punch`, centro inactivo o empresa sin Asistencia.
  - Rutas bajo `a/{tenant:slug}/sign` (la cookie del kiosco tiene `path=/a/{slug}`, `KioskController.php:222`; fuera de ahí no llega): `GET` → `signatures.tablet.show`; `POST identify` (gafete + PIN → pendientes `onTablet` de todas las fuentes + boleto); `POST open` (boleto + `kind` + `reference` → texto + boleto); `POST sign` (boleto + trazo + PIN otra vez → `signWithBadge`).
  - `TabletTicket::issue(string $kioskId, string $badgeId): string`, `spend(string $ticket, string $kioskId): ?string` — caché, un solo uso, `config('signatures.tablet_idle_seconds')`.
  - `config/signatures.php` (+ `.env.example`): `tablet_idle_seconds` = 60 y `pending_seconds` = 60 (perilla para el Browser y para afinar en piso).
  - `tablet-idle.ts`: `idleDeadline(lastActivity: number, now: number, idleMs: number): boolean`; la página recibe `idleSeconds` en sus props.

**Decisiones fijas:** en la tableta el trazo es obligatorio (el nivel «Firmado en la tableta» es gafete + PIN + trazo, §6); «No puedo trazar» ahí dice «Firme desde su celular o pida a RH la hoja en papel» (ambigüedad reportada: §5 no dice qué hace la tableta con quien no puede trazar). Sin pantalla emparejada → el mismo 404 antes de leer el gafete (como `KioskBadgeController::screen`). Cualquier falla del gafete → `not_recognized`; boleto vencido o de otra pantalla → `start_over`. El PIN del paso final debe ser del mismo gafete del boleto. Solo documentos `onTablet` (fuera contrato, equipo y visitas). Throttle propio `signatures-tablet` por pantalla, dirección y gafete.

- [ ] **Step 1: Tests que fallan:** `PairedScreensTest` (los cinco casos de `null` y el feliz); `TabletTest`: «without a paired screen it is a 404 before reading the badge»; «lists only tablet documents of the identified person»; «never lists documents before the PIN»; «signs with stroke and the PIN again» (acta `Medium`, `badge_id`); «a wrong PIN at the last step signs nothing»; «a ticket older than 60 s starts over» (`travel(61)->seconds()`); «a ticket is spent once»; «an invalid stroke is refused». Vitest de `idleDeadline` (59 999 / 60 000). Browser: «the tablet closes by itself when idle» (con `tablet_idle_seconds` = 2 en el test, `eventually()` espera «Escriba su gafete»; no hay `wait(n)`).
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Attendance/PairedScreensTest.php tests/Feature/Signatures/TabletTest.php` → FAIL.
- [ ] **Step 3:** Implementar; la pantalla sigue el lienzo («lista de la tableta») y la marca de la empresa.
- [ ] **Step 4:** → PASS; Browser `SignaturesTabletTest` → PASS.
- [ ] **Step 5:** commits: `"Asistencia: contrato de la pantalla emparejada"`, `"Firmas: documentos por firmar en la tableta con gafete, trazo y PIN"`.

### Patrón de cada módulo (T8–T13)

Cada módulo: (1) una clase `Support/{Module}SignableSource` que implementa `SignableSource` y se etiqueta con
`SignableSource::TAG` en su provider; (2) su acuse guarda `signature_id uuid null` (columna nueva, sin FK a otra tabla de
módulo); `null` con fecha de acuse = «Confirmación sin firma»; (3) su acción acepta `?string $signatureId = null` (la
historia de la empresa demo sigue llamándola sin acta); (4) su página cambia el botón de un toque por un enlace a
`signatures.portal.show` (o `tenant.signatures.show`) y, ya firmado, muestra «Ver mi acta»; (5) su ruta vieja de un toque
queda solo para quien no tiene llave (`worker.keyless`, T8); (6) su expediente, donde lista personas, agrega folio y nivel del acta; donde solo da conteos, los da por nivel
(«con su llave», «en la tableta», «sin firma») y dice que cada acta se verifica por su folio y QR; (7) su criterio en `docs/normas` dice cómo se firma ahora. Tests de cada uno: humo del flujo con
`SoftAuthenticator`, otra empresa 404, documento ajeno 404, el acuse queda en la misma transacción que el acta, y las
props de la página de RH sin trazo ni texto de acta.

**Filas anteriores a este PR:** un acuse de un toque con `signature_id` `null` sí fue una confirmación sin firma: el rótulo
es exacto. Los únicos acuses firmados con llave antes de este PR son el contrato (T12) y el acuerdo de jornada (T13), y
esos conservan su columna de llave, así que nunca se rotulan «sin firma».

### Task 8: Difusión (acuse de política) + `worker.keyless` + el celular de punta a punta

**Files:**
- Create: `app/Modules/Disclosure/Support/PolicySignableSource.php`, migración `2027_02_26_110000_add_signature_id_to_disclosure_acknowledgments.php`, `app/Modules/WorkerAccess/Http/Middleware/RequireNoKey.php` (alias `worker.keyless`)
- Modify: `app/Modules/Disclosure/Actions/Acknowledge.php`, `routes/disclosure-portal.php`, la página de política del portal, `resources/views/disclosure/dossier-print.blade.php` y `resources/views/tenancy/nom035-dossier-print.blade.php` (conteos por nivel, leídos por el contrato público de Difusión que ya usa Tenancy), `docs/normas/nom-035/criterios.md` (criterio de difusión del acuse)
- Test: `tests/Feature/Disclosure/PolicySignatureTest.php`, `tests/Feature/WorkerAccess/RequireNoKeyTest.php`, `tests/Browser/SignaturesTest.php` (punta a punta)
- Tests existentes que cambian: `tests/Feature/Disclosure/PortalPolicyTest.php` — los casos que confirman con un toque pasan a una persona **sin** llave (spec §7 «Acuses de un toque (decidido): todos … pasan a trazo y llave»; §6 «quien no tiene llave … sigue confirmando con código»).

**Interfaces:** kind `disclosure.policy`, reference = id de la `Acknowledgment`; texto = las secciones del documento publicado (encabezado + texto + incisos); `onTablet` sí; `unsignedUrl` = `portal.policy.acknowledge`; `ability()` = `manage-disclosure` (el de T3; confirmar el nombre exacto en `docs/normas/permisos`). Vence: una versión nueva pide otro acuse (regla de hoy).
- [ ] **Step 1: Tests que fallan:** `RequireNoKeyTest`: «lets a person without a key through»; «refuses a person with a key in use with 409 and a link to sign». `PolicySignatureTest`: «signing the policy records the acta and the acknowledgment with its id»; «a superseded version cannot be signed» (`changed`); «the dossier prints folio and level»; «an unsigned confirmation prints «Confirmación sin firma»». Browser: «a person signs the policy from the phone end to end» (`withFingerprintReader`, `mobile: true`: leer → trazar con `mouse` → «Confirmar con su llave» → «Firmado» → «Ver mi acta»).
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Disclosure tests/Feature/WorkerAccess/RequireNoKeyTest.php` → FAIL.
- [ ] **Step 3–4:** Implementar según el patrón; → PASS (`PortalPolicyTest` con su cambio nombrado).
- [ ] **Step 5:** commits: `"Acceso: la confirmación sin firma solo para quien no tiene llave"`, `"Difusión: la política se firma con trazo y llave"`.

### Task 9: Ley Silla (acuse de riesgos, evaluación de la Comisión y constancia «no aplica»)

**Files:**
- Create: `app/Modules/Seating/Support/{RisksSignableSource.php, AssessmentSignableSource.php, AssessmentText.php}`, migración `…_120000_add_signature_ids_to_seating.php` (`risk_acknowledgments.signature_id`, `risk_assessments.signature_id`)
- Modify: `Actions/AcknowledgeRisks.php`, `Actions/SignAssessment.php` (recibe `?string $signatureId = null` — `database/seeders/Demo/Stories/SeatingStory.php` la llama sin acta —; con acta compara el texto que congela con `AssessmentText` y no firma si difiere), `resources/views/seating/dossier-print.blade.php` (folio y nivel por evaluación y por acuse), `Http/Controllers/AssessmentController.php` (`sign` deja de existir como POST directo: redirige a `tenant.signatures.show`), las páginas, `docs/normas/ley-silla/criterios.md`
- Constancia «no aplica» de Ley Silla (spec §7): `Support/CertificateSignableSource.php`, `seating_profiles.certificate_signature_id` en la misma migración, `Actions/DeclareProfile.php` (declarar otra vez la deja en `null`) y `resources/views/seating/certificate-print.blade.php`; kind `seating.certificate`, cuenta de quien declaró, tableta no, firmar es un paso aparte.
- Tests existentes que cambian: `tests/Feature/Seating/SignAssessmentTest.php` y `AssessmentTest.php` (firmar exige la llave de la cuenta: spec §7 «la evaluación de riesgo no queda firmada sin la llave»); `AcknowledgmentsTest.php` (un toque solo sin llave).

**Interfaces:** `seating.risks` (persona, tableta sí, reference = id de la evaluación firmada), `seating.assessment` (cuenta, integrante de la Comisión del centro vía `Telework\Contracts\Committee::isMember`, tableta no). `AssessmentText::of(RiskAssessment $a, array $facts, int $score, string $level): string`. Vence: solo una evaluación nueva firmada.
- [ ] **Step 1: Tests que fallan:** «a member signs the assessment with the account key and the assessment is signed with the acta id»; «a non-member gets 404 at the sign page»; «an assessment whose facts changed between reading and signing is not signed» (`changed`); «changing measures does not ask the risks again»; «the declarer signs the «no aplica» certificate»; «declaring the profile again clears the certificate's acta»; «the person signs the risks at the tablet».
- [ ] **Step 2–4:** `php artisan test --compact tests/Feature/Seating` → FAIL → implementar → PASS.
- [ ] **Step 5:** commits: `"Ley Silla: la Comisión firma la evaluación con su llave"`, `"Ley Silla: el acuse de riesgos se firma con trazo y llave"`, `"Ley Silla: la constancia de que no aplica se firma"`.

### Task 10: Teletrabajo (documentos, equipo, visita, constancia «no aplica»)

**Files:**
- Create: `app/Modules/Telework/Support/{DocumentSignableSource.php, EquipmentSignableSource.php, VisitSignableSource.php, CertificateSignableSource.php}`, migración `…_130000_add_signature_ids_to_telework.php` (acuses, equipo, autorizaciones de visita, `telework_profiles.certificate_signature_id`)
- Modify: `Actions/{Acknowledge.php, RespondEquipment.php, ConfirmVisitAuthorization.php, DeclareApplicability.php}` (declarar otra vez deja `certificate_signature_id` en `null`), `routes/telework-portal.php` (`worker.keyless`), páginas del portal y del panel, `resources/views/telework/dossier-print.blade.php`, la constancia, `docs/normas/nom-037/criterios.md`
- Tests existentes que cambian: `tests/Feature/Telework/{AcknowledgementsTest.php, EquipmentTest.php, EvidenceAndVisitsTest.php, PortalTest.php, AcknowledgementPagesTest.php}` (un toque solo sin llave; la Comisión firma en el panel con su llave: spec §7, tabla).

**Interfaces:**
- `telework.document`: persona (tableta sí) o integrante de la Comisión con cuenta (tableta no). PDF: `fileSha256` = SHA-256 de los bytes del archivo (leídos del disco de la versión), texto = «Documento: {tipo}, versión {n}, archivo {nombre}, huella {hash}»; escrito con preguntas: sus secciones. Los archivos de una versión ya no se borran ni se reemplazan (`routes/telework.php:106`, garantía existente; un test lo fija).
- `telework.equipment`: persona, tableta no; texto redactado, recibe: «Recibí {artículo} ({descripción}) el {fecha}.»; rechaza: «No recibo {artículo}. Motivo: {motivo}.» — `answer = ['received' => bool, 'reason' => ?string]` (motivo obligatorio al rechazar, ≤ 500); va en el texto y la respuesta solo se guarda al firmar, desde `signed()`.
- `telework.visit`: persona, tableta no; texto: «Autorizo la visita a mi lugar de trabajo en {domicilio} el {fecha y hora}, para {motivo}.»
- `telework.certificate`: cuenta de quien declaró, tableta no; firmar es un paso aparte en la constancia (spec §7: la declaración surte efecto como hoy).
- Las columnas de IP de teletrabajo se quedan como están (decisión del diseñador 6); el acta no guarda IP.
- [ ] **Step 1: Tests que fallan:** uno feliz por kind; «refusing equipment signs the reason»; «a Comisión member signs a document in the panel»; «declaring again clears the certificate's acta»; «a signed document version's file cannot be deleted»; tableta: solo `telework.document` de persona.
- [ ] **Step 2–4:** `php artisan test --compact tests/Feature/Telework` → FAIL → implementar → PASS.
- [ ] **Step 5:** un commit por kind.

### Task 11: Vacaciones (constancia anual congelada)

**Files:** `app/Modules/Leave/Support/StatementSignableSource.php`, migración `…_140000_add_signature_id_to_leave_statements.php`, `Actions/AcknowledgeStatement.php`, `routes/leave-portal.php` (`worker.keyless`), la página de la constancia, `resources/views/leave/statement-print.blade.php`, `docs/normas/vacaciones/criterios.md`.
- Tests existentes que cambian: `tests/Feature/Leave/PortalStatementTest.php` (un toque solo sin llave).

**Interfaces:** `leave.statement`, persona, tableta sí; texto = las líneas de `StatementSheet` del momento de firmar, que **quedan congeladas en el acta** (la constancia se calcula al vuelo: el acta es la versión firmada). Impresa con acta: «Firmada por {nombre} el {fecha} · Acta {folio}» en lugar de la línea. Vence: solo la reemisión.
- [ ] **Step 1: Tests que fallan:** «the signed text stays the same after the balances move» (firmar, agregar un movimiento, el acta conserva el texto anterior); «the print shows the acta folio»; tableta.
- [ ] **Step 2–5:** `php artisan test --compact tests/Feature/Leave` → FAIL → PASS → `git commit -m "Vacaciones: la constancia se firma y queda congelada en el acta"`.

### Task 12: Ingreso (acuse del contrato)

**Files:** `app/Modules/Onboarding/Support/ContractSignableSource.php`; migración `…_150000_add_signature_to_contract_acknowledgement.php` (agrega `acknowledged_signature_id`; `acknowledged_credential_id` queda para los acuses anteriores, ya no se escribe; `acknowledged_text` se queda porque `FillContract` decide con él si el acuse venció); `Actions/AcknowledgeContract.php` (recibe `signatureId`); `Models/EmploymentContract.php`; `FillContract.php:50-52` no cambia (sigue comparando `acknowledged_text`: `ContractDraft::sha256()` en `Support/ContractDraft.php:61-66` es la huella de las cláusulas, no de `text()`, así que no la sustituye); quita `ContractAcknowledgementController` y sus dos rutas de `routes/onboarding-portal.php`; «Mi ingreso» enlaza a `signatures.portal.show`; `docs/normas/reclutamiento/criterios.md` C-16.
- Tests existentes que cambian: `tests/Feature/Onboarding/EmploymentContractTest.php` — «acknowledgement needs a valid passkey signature for this contract» pasa a firmar por `Signatures` (spec §8: el reto es la huella; §12: C-16 se actualiza); «a changed contract needs a new acknowledgement» y «reopens «Mi ingreso» when RH changes…» siguen con el mismo nombre y aserciones, por el flujo nuevo.

**Interfaces:** `onboarding.contract`, persona, tableta no, `unsignedUrl` `null` (nunca sin firma). C-16 nuevo: la llave firma la huella del manifiesto (que incluye el texto); la firma válida del contrato sigue en papel.
- [ ] **Step 1–5:** tests que fallan → `php artisan test --compact tests/Feature/Onboarding` FAIL → implementar → PASS → `git commit -m "Ingreso: el acuse del contrato es un acta de firma"`.

### Task 13: Asistencia (acuerdo en paso aparte y semana con acta)

**Files:**
- Create: `app/Modules/Attendance/Support/{AgreementSignableSource.php, WeekAnswerText.php}`, migración `…_160000_add_signature_ids_to_attendance.php` (`attendance_agreement_acceptances.signature_id`, `attendance_weekly_confirmations.signature_id`, que apunta a la última respuesta; las anteriores siguen en `signatures` con el mismo `kind` y `reference`)
- Modify: `Http/Controllers/MarkController.php` (quita `accept()` de `store`, `:185-188` y `:260-276`; `agreement_not_accepted` devuelve el texto y la persona queda recordada en la sesión como hoy, `SESSION_KEY`), `Http/Requests/MarkRequest.php` (sin `agreementVersion`; el de las marcas sin conexión no cambia), `Http/Controllers/AgreementController.php` (opciones con trazo → `beginWithWorkerKey` para la persona recordada por Marcar o por `WorkerSession`; distinta de quien firma → 404), `Http/Controllers/KioskBadgeController.php` (quita `accept`; la ruta `attendance.device.kiosk.badge.accept` desaparece; sin acuerdo responde `agreement_not_accepted` y la pantalla lleva a «Documentos por firmar»), `Http/Controllers/WeekController.php` (al leer recuerda en sesión 10 min a la persona verificada; `confirm`/`dispute` piden opciones con `answer`, `reason` y `digest` y completan con `complete()`), `Actions/{AcceptAgreement.php, ConfirmWeek.php, DisputeWeek.php}` (`?string $signatureId`), frontend de Marcar, del kiosco y de «Mi semana» (paso «leer, trazar, firmar» con `SignSteps`/`SignaturePad` de `components/humetria`), `docs/normas/jornada/criterios.md` (5.1 y los que nombran el acuerdo y la confirmación semanal)
- Tests existentes que cambian: `tests/Feature/Attendance/PunchTest.php` (los casos que aceptan el acuerdo dentro de la marca pasan a «la marca se rechaza hasta firmar el acuerdo aparte»: spec §7 «(decidido) Un paso aparte … una vez por versión, antes de marcar»), `tests/Feature/Attendance/WeekTest.php` (confirmar y objetar firman el reto ligado: spec §8 «La semana confirmada deja un acta cada vez que se contesta»), `tests/Browser/AttendanceKioskBadgeTest.php` y `AttendancePunchTest.php` (el acuerdo ya no se acepta en el paso del gafete ni en la marca), `tests/Js` de `punch-agreement`/`kiosk-flow` si fijan la aceptación en línea.

**Interfaces:** `attendance.agreement` (persona, trazo sí, tableta sí, `unsignedUrl` `null`, reference = versión); `attendance.week` (persona, **sin trazo**, tableta no — la tableta contesta la semana «como hoy», sin acta; reference = `{inicio}` (Y-m-d); `answer = ['answer' => 'confirm'|'dispute', 'reason' => ?string, 'digest' => string]`; texto = `WeekAnswerText::of(array $week, array $answer)` con la semana que se leyó (`PersonWeek::of`); `signed()` llama `ConfirmWeek`/`DisputeWeek` con el `digest`, así una semana que cambió da `false` → `changed`). Las marcas sin conexión siguen exigiendo el acuerdo aceptado antes (sin cambio).
- [ ] **Step 1: Tests que fallan:** «a mark without the agreement is refused with its text and records nothing»; «the agreement is signed once per version with stroke and key, then the mark goes through»; «a new version asks to sign again»; «the agreement signed by a key of another person than the one Marcar remembers is refused»; «each week answer leaves its own acta, the earlier one is kept»; «a dispute's reason is in the signed text»; «the tablet asks for the agreement through Documentos por firmar».
- [ ] **Step 2–4:** `php artisan test --compact tests/Feature/Attendance/PunchTest.php tests/Feature/Attendance/WeekTest.php tests/Feature/Attendance` → FAIL → implementar → PASS; Browser de Marcar y kiosco → PASS.
- [ ] **Step 5:** commits: `"Asistencia: el acuerdo se firma aparte, antes de marcar"`, `"Asistencia: cada respuesta de la semana deja su acta"`.

### Task 14: Humi y criterios de la plataforma

**Files:**
- Create: `app/Modules/Signatures/Data/SignatureCounts.php`, `app/Modules/Assistant/Support/Readers/SignaturesReader.php`, `docs/normas/firmas/criterios.md`
- Modify: `Contracts/SignatureRecords.php` (`counts(): SignatureCounts`), `app/Modules/Assistant/Providers/AssistantServiceProvider.php` (lector y su llave en `GetComplianceOverview`), `config/humi.php` (`'Firmas' => 'docs/normas/firmas/criterios.md'`), `app/Modules/Signatures/README.md`
- Test: `tests/Feature/Assistant/SignaturesReaderTest.php` (y `ModuleCoverageTest` en verde sin exención)

**Interfaces:** `SignatureCounts(array<string, array{strong: int, medium: int}> $signedByModule, array<string, int> $pendingByModule)`; pendientes = `pendingCount()` de cada fuente. El lector solo da conteos y estados: nunca nombres, textos ni folios.
- Criterios `firmas` (`### C-NN. Título · Fuente`): qué es un acta y qué guarda; niveles y cómo se llaman; manifiesto y reto; verificación pública; tableta; confirmación sin firma; cuándo vence; lo que sigue en papel y lo **pendiente de abogado** (valor del trazo, NOM-151), sin prometer equivalencia con la autógrafa.
- [ ] **Step 1: Tests que fallan:** «reports signed counts by module and level and pending by module»; «never carries a name, a text or a folio» (centinelas); «another company's actas are not counted».
- [ ] **Step 2–5:** `php artisan test --compact tests/Feature/Assistant` → FAIL → PASS → `git commit -m "Humi: conteos de firmas por módulo y nivel"`.

### Task 15: Cierre

- [ ] Revisar en el navegador, claro/oscuro, 375/768/1024/1350/2000 px: firmar (portal y panel), firmado, tableta, acta impresa y verificación, contra el lienzo.
- [ ] `vendor/bin/pint --test`, `vendor/bin/phpstan`, `npm run check`, `npm run types:check`.
- [ ] Verificar capacidad (sin otra corrida pesada, carga < núcleos) y correr la suite completa local (`composer test` y `composer test:browser` tras `npm run build`); actualizar `tests/.pest/shards.json` si el CI lo pide.
- [ ] `composer mutate:changed` acotado a las clases nuevas de `Signatures` (mínimo 95); un mutante vivo pide su test.
- [ ] Preguntar a Victor «¿Creo el PR?».

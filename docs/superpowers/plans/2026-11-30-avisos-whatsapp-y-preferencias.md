# Avisos por WhatsApp y preferencias de avisos — plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Que todo aviso con plantilla aprobada salga por WhatsApp además del correo, con temas que la empresa y la persona encienden o apagan, sin que nadie se quede sin enterarse.

**Architecture:** Messaging conoce categoría, tema y si una plantilla está habilitada (`TemplateCatalog`); Tenancy guarda los temas de la empresa (`CompanyNoticeTopics`) y WorkerAccess los silencios de la persona (`NoticeMutes`). `PortalNotices::send()` deja de elegir canal: el módulo manda **siempre** su correo y el remitente decide aparte el WhatsApp (empresa abierta, tema, silencio, plantilla habilitada, cupo de avisos al 80 %). Reclutamiento tiene su propio remitente para candidatos con consentimiento propio; su botón usa la misma dirección corta `/m/{code}`.

**Tech Stack:** Laravel 13 + Pest 5 (Postgres 5433), Larastan max, Inertia + React + TypeScript strictest, WhatsApp Cloud API detrás de `WhatsAppGateway`.

**Spec:** `docs/superpowers/specs/2026-11-30-avisos-whatsapp-y-preferencias-design.md` (decisiones 1–6 de Victor, cerradas). Textos y botones de cada plantilla: `docs/superpowers/specs/2026-11-28-whatsapp-plantillas-levantamiento.md`.

## Global Constraints

- CLAUDE.md manda: TDD estricto (test primero, verlo fallar por la razón correcta); un test existente solo cambia cuando el diseño cambia el comportamiento, y el paso lo dice citando la decisión.
- Larastan `level: max` sin `@phpstan-ignore`, baseline, `assert()`, `@var` inline ni casts para callarlo; TS sin `as`, `!`, `any`, `@ts-*`.
- Solo `Contracts`, `Events` y `Data` cruzan módulos (`tests/Unit/ArchitectureTest.php`). Clases concretas `final`. Factories en `database/factories/{Module}/` con `#[UseFactory]`.
- Toda tabla nueva lleva `tenant_id`, `BelongsToCurrentTenant`, FK, `unique`, y entra a `tests/Feature/TenantScopedModelsTest.php`; aislamiento A/B por consulta y por URL (404).
- Logs `modulo.accion` en pasado, datos en el contexto; nunca celulares, correos, nombres ni respuestas en logs ni bitácora. Toda acción que cambia estado escribe log (`tests/Unit/ActionsLogTest.php`); todo evento auditado lleva etiqueta (`tests/Unit/AuditEventLabelsTest.php`).
- Job nuevo de un solo correo: `tries = 3`, `backoff = [60, 300]`, `ShouldQueueAfterCommit`, y entra en `tests/Unit/MailJobRetriesTest.php`.
- Ruta nueva: con nombre, en `RouteSecurityTest` si es pública; FormRequest con `authorize()` (403 antes de validar, `FormRequestAuthorizationTest`); atributo nuevo en `lang/es/validation.php` → `attributes`.
- Configuración nueva → `config/*.php` + `.env.example` (`tests/Unit/EnvExampleTest.php`).
- Plantillas: nombre `snake_v{n}`, pie `Humetría` (`ACCENTED_FOOTER`), ejemplos de `TemplateRegistry::EXAMPLES` **iguales a los enviados a Meta**; botón de aviso `https://…/m/{{1}}` (`worker.notice.short`), variable solo al final.
- Umbral de avisos: `WhatsAppQuota::NOTICE_PERCENT = 80` del cupo del mes (plan u tope del dueño); invitaciones y lanzamientos usan el 100 %.
- Versión nueva del consentimiento del dueño: `2026-12-01`.
- Tests acotados mientras se trabaja (`php artisan test --compact --filter=…` o la ruta; `composer test:fast`), Pint y PHPStan. Nunca la suite completa salvo en la tarea de cierre, con turno del orquestador. Mutación solo ahí y acotada.
- Textos de UI en español (es-MX): el panel y el portal tutean; las plantillas y correos a la persona tratan de «usted» como hoy. Identificadores en inglés.
- Un commit = un comportamiento, en verde, a nombre del usuario, sin atribución. Sin push ni PR.

## Review Focus

1. **Reintento del job de un aviso.** El job manda primero el correo y después llama a `PortalNotices::send()`: un reintento por falla del servidor de correo no deja un segundo WhatsApp en cola. Test en la Tarea 11.
2. **La empresa quita «la persona puede apagarlo» después de que alguien apagó el tema.** El silencio guardado se ignora y el WhatsApp sale. Test en la Tarea 11.
3. **El 80 % exacto.** Con 1000 de cupo, el aviso 800 entra y el 801 no; la cuota que muestra Canales sigue siendo 1000 (`usage_counters.quota` no se reescribe con el techo). Test en la Tarea 9.
4. **Nadie a quien escribir.** Un aviso a una persona sin correo y con WhatsApp cerrado (tema apagado, sin celular, STOP) no lanza excepción: deja `worker_access.notice_whatsapp_skipped` con su razón y nada más. Test en la Tarea 11.
5. **El candidato retira el consentimiento con un WhatsApp ya en cola.** El job lee al correr: `CandidateNoticeLinks::whatsApp()` devuelve null y la entrega termina como `InvitationClosed`, sin cobro. Test en la Tarea 21.

## Textos por aprobar (Victor, antes de las tareas que los fijan)

La Tarea 1 es la puerta: estas cadenas quedan fijadas por tests de las tareas 6b, 20 y 26–29. Borradores:

**Las 7 `_v2` UTILITY** (mismos botones que su `_v1`; pie `Humetría`):

| Plantilla | Texto |
|---|---|
| `trauma_invite_v2` | Hola, buen día. {{empresa}} registró una solicitud para que conteste un cuestionario confidencial sobre su trabajo. Tiene hasta el {{fecha_limite}} para hacerlo. Su enlace es personal y solo sirve una vez. |
| `leave_days_granted_v2` | Hola, buen día. Se actualizó su saldo de vacaciones en {{empresa}}: ahora tiene {{dias}} días disponibles. El detalle está en su portal. |
| `support_waiting_v2` | Hola, buen día. Tiene un aviso pendiente de {{empresa}} en su portal personal. Solo usted puede verlo. |
| `telework_invite_v2` | Hola, buen día. {{empresa}} registró su teletrabajo y le pide completar su lista de verificación. Puede hacerlo en su portal. |
| `telework_reminder_v2` | Hola, buen día. Su lista de verificación de teletrabajo en {{empresa}} sigue pendiente. Puede completarla en su portal. |
| `seating_questions_v2` | Hola, buen día. {{empresa}} registró su puesto como de trabajo de pie y tiene dos preguntas pendientes sobre él. Puede contestarlas en su portal. |
| `engagement_feedback_v2` | Hola, buen día. {{empresa}} registró en su portal las acciones que tomará a partir de la encuesta de clima. Puede consultarlas ahí. |

**Consentimiento del dueño** (versión `2026-12-01`): el texto del diseño, tal cual. Respuestas de servicio: STOP → «A partir de hoy no recibirá mensajes por WhatsApp de Humetria. Para volver a recibirlos, responda ALTA.»; ALTA → «A partir de hoy volverá a recibir por este número los mensajes de sus encuestas y trámites. Para darse de baja, responda STOP.» Banner de Canales: «WhatsApp en pausa: acepta el texto nuevo para volver a escribirle a tu gente por WhatsApp.» Pendiente: «Aceptar el texto nuevo de WhatsApp» · «Revisar». Correo al dueño, asunto «WhatsApp está en pausa en {empresa}», cuerpo «Actualizamos el texto que aceptas para escribirle a tu gente por WhatsApp: ahora cubre también los avisos de sus trámites. Mientras no lo aceptes, todo sale por correo.» · botón «Revisar Canales».

**Candidatos:** casilla «Quiero recibir por WhatsApp los avisos de esta postulación (novedades, entrevistas y propuestas). Puedo darme de baja respondiendo STOP.» Párrafo nuevo del aviso de privacidad por omisión: «Si usted lo acepta, usaremos su celular para enviarle por WhatsApp, desde el número de Humetría, avisos de su postulación: novedades, entrevistas y propuestas. Puede retirar este consentimiento en su página de seguimiento o respondiendo STOP.»

**Mis avisos:** obligatorios «Tu empresa te los manda siempre»; sin celular «No tienes un celular registrado: tus avisos te llegan por correo. Pide a RH que lo registre.»

---

### Task 0: Preparar el worktree

**Files:** ninguno del repo.

- [ ] **Step 1:** `composer worktree:setup` (base de pruebas propia, `.env`, `vendor`, build). Esperado: termina sin error y crea la base del worktree.
- [ ] **Step 2:** `php artisan test --compact tests/Unit/Messaging/TemplateRegistryTest.php` → PASS (la base y el arranque funcionan).

### Task 1: Puerta — Victor aprueba los textos

- [ ] **Step 1:** El orquestador manda a Victor la sección «Textos por aprobar» y la lista de contradicciones resueltas (al final). Sin respuesta, se avanza con las tareas que no fijan textos (2–5, 6a, 7–12, 14–19, 21–25 y 30).
- [ ] **Step 2:** Lo aprobado se copia tal cual a esta sección del plan y se commitea: `git commit -m "Plan: textos aprobados por Victor"`.

### Task 2: Categoría MARKETING y 131049 que cae a correo

**Files:**
- Modify: `app/Modules/Messaging/Enums/TemplateCategory.php`, `app/Modules/Messaging/Support/TemplateDefinition.php`, `app/Modules/Messaging/Support/TemplateRegistry.php`, `app/Modules/Messaging/Support/WhatsAppErrorMap.php`, `app/Modules/Messaging/Data/FailureCause.php`
- Test: `tests/Unit/Messaging/TemplateRegistryTest.php`, `tests/Unit/Messaging/WhatsAppErrorMapTest.php`

**Interfaces:**
- Produces: `TemplateCategory::Marketing = 'MARKETING'`; `TemplateDefinition` con `public TemplateCategory $category` promovido (por omisión `Utility`); `FailureCause::MarketingLimited = 'marketing_limited'`, en `fallsBackToMail()`.

- [ ] **Step 1:** Tests: `it('marks the seven templates Meta took as MARKETING')` → `get($k)->category === TemplateCategory::Marketing` para `trauma_invite_v1, leave_days_granted_v1, support_waiting_v1, telework_reminder_v1, telework_invite_v1, seating_questions_v1, engagement_feedback_v1` (solo las siete del diseño: `engagement_invite_v1`, `seating_invite_v1` y `worker_invite_v1` quedan `Utility` en el código, como afirman `MessagingConsoleTest:57` y el dataset de `TemplateRegistryTest:18`); el resto `Utility` salvo `proof_code_v1`. `it('maps 131049 to a cause that falls back to mail')` → `fromCode(131049) === FailureCause::MarketingLimited` y `->fallsBackToMail()` true. El test que hoy afirma `EcosystemBlocked` para 131049 cambia (decisión 3).
- [ ] **Step 2:** `php artisan test --compact --filter='TemplateRegistryTest|WhatsAppErrorMapTest'` → FAIL (caso inexistente).
- [ ] **Step 3:** Implementar: caso del enum; `category` como parámetro del constructor; `template(...)` del registro recibe `TemplateCategory $category = TemplateCategory::Utility`; 131049 → `MarketingLimited`. `tests/Feature/Operations/MessagingConsoleTest.php` no cambia (sus plantillas siguen `UTILITY`).
- [ ] **Step 4:** Mismo comando → PASS; `vendor/bin/pint --dirty` y `vendor/bin/phpstan analyse app/Modules/Messaging` → `[OK] No errors`.
- [ ] **Step 5:** `git commit -m "Messaging distingue las plantillas que Meta tomó como MARKETING y un 131049 cae a correo"`

### Task 3: Cobro por categoría

**Files:**
- Modify: `config/billing.php` (`whatsapp.costs`), `app/Modules/Billing/Support/MessagingCost.php`, `app/Modules/Billing/Contracts/WhatsAppQuota.php`, `app/Modules/Billing/Support/LedgerWhatsAppQuota.php`, `app/Modules/Billing/Listeners/CountWhatsApp.php`, `app/Modules/Messaging/Events/WhatsAppMessageAccepted.php`, sus tres emisores (`Jobs/SendWhatsAppMessage.php`, `Actions/HandleMetaEvents.php`, `Actions/ReconcileUnknown.php`), `TemplateRegistry`
- Test: `tests/Unit/Billing/MessagingCostTest.php`, `tests/Feature/Billing/WhatsAppMeterTest.php`

**Interfaces:**
- Produces: `MessagingCost::at(CarbonImmutable $when, string $category = 'UTILITY'): UnitCost`; `WhatsAppQuota::price(string $category = 'UTILITY'): MessagePrice`; `WhatsAppMessageAccepted(string $deliveryId, string $tenantId, string $category = 'UTILITY')`; `TemplateRegistry::categoryOf(?string $key): TemplateCategory` (null o desconocida → `Utility`).
- Config: cada entrada de `billing.whatsapp.costs` lleva `category`; se agregan `MARKETING` (`unit_cost_micros` 750_000, «Supuesto por confirmar (Victor): tarifa de marketing de Meta en México») y `AUTHENTICATION` (170_000, mismo supuesto).

- [ ] **Step 1:** Tests: `it('takes the entry of the category asked for')` (UTILITY 170_000, MARKETING 750_000); `it('refuses a category with no entry in force')`; el test «ships with the provisional cost» suma la fila MARKETING. `it('charges an accepted MARKETING message at its own price')`: evento con `category: 'MARKETING'` → `UsageEvent` con el costo de MARKETING.
- [ ] **Step 2:** `php artisan test --compact --filter='MessagingCostTest|WhatsAppMeterTest'` → FAIL (`at()` no acepta categoría; el evento no la lleva).
- [ ] **Step 3:** Implementar: filtrar por `category` al elegir la entrada; el listener pasa `$event->category`; los tres emisores pasan `$registry->categoryOf($delivery->template)->value`.
- [ ] **Step 4:** `php artisan test --compact --filter='MessagingCostTest|WhatsAppMeterTest'` → PASS; Pint; PHPStan sobre Billing y Messaging.
- [ ] **Step 5:** `git commit -m "Billing cobra cada WhatsApp aceptado a la tarifa de su categoría"`

### Task 4: Lista `whatsapp.templates.enabled` y contrato `TemplateCatalog`

**Files:**
- Modify: `config/whatsapp.php`, `.env.example`, `app/Modules/Messaging/Support/TemplateRegistry.php`, `app/Modules/Messaging/Providers/MessagingServiceProvider.php`, `tests/Pest.php:1294`, `tests/Feature/WorkerAccess/PortalNoticesTest.php:41,99`
- Create: `app/Modules/Messaging/Contracts/TemplateCatalog.php`
- Test: `tests/Unit/Messaging/TemplateCatalogTest.php`

**Interfaces:**
- Produces: `interface TemplateCatalog { public function enabled(string $key): bool; public function notice(string $key): NoticeTemplate; }` (`notice()` llega en la Tarea 5). `TemplateRegistry implements TemplateCatalog`, enlazado en el provider.
- Config: `'templates' => ['worker_invite_v2' => (bool) env('WHATSAPP_WORKER_INVITE', false), 'enabled' => [...APPROVED, ...extra]]`, donde `APPROVED` es la lista literal en `config/whatsapp.php` de las plantillas que Meta tiene **aprobadas** (la Tarea 6a la confirma con el MCP; nunca las 7 MARKETING v1 ni una `_v2` pendiente) y `extra` sale de `env('WHATSAPP_TEMPLATES_ENABLED', '')` separada por comas (para sumar cada `_v2` el día que Meta la apruebe sin esperar un deploy). Se quita `portal_notices` y `WHATSAPP_PORTAL_NOTICES`. Decisión de Victor: lo aprobado sale solo, sin configurar nada en Dokploy. Las invitaciones que hoy salen no consultan la lista.

- [ ] **Step 1:** Tests: `enabled('leave_decision_v1')` true con la config por omisión (está aprobada); `enabled('trauma_invite_v1')` false (MARKETING); false con `config(['whatsapp.templates.enabled' => []])`; una `_v2` pendiente false por omisión y true al agregarla en la config; `enabled('nope_v1')` false (no lanza). Los dos tests y el helper de `Pest.php` que ponían `portal_notices => true` pasan a poner la lista con la plantilla que usan (decisión 3 del diseño: la lista sustituye al interruptor).
- [ ] **Step 2:** `php artisan test --compact --filter='TemplateCatalogTest|PortalNoticesTest'` → FAIL (`TemplateCatalog` no existe).
- [ ] **Step 3:** Implementar. `PortalNoticeSender` lee `TemplateCatalog::enabled($notice->template)` en lugar de `portal_notices` (cambio mínimo; la mecánica nueva es la Tarea 11).
- [ ] **Step 4:** `php artisan test --compact --filter='TemplateCatalogTest|PortalNoticesTest|EnvExampleTest'` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Cada plantilla de aviso se habilita por nombre en whatsapp.templates.enabled"`

### Task 5: Temas — `NoticeTopic` y tema y obligatoriedad por plantilla

**Files:**
- Create: `app/Modules/Tenancy/Data/NoticeTopic.php`, `app/Modules/Messaging/Data/NoticeTemplate.php`
- Modify: `TemplateDefinition.php`, `TemplateRegistry.php`, `Contracts/TemplateCatalog.php`
- Test: `tests/Unit/Tenancy/NoticeTopicTest.php`, `tests/Unit/Messaging/TemplateCatalogTest.php`

**Interfaces:**
- Produces: `enum NoticeTopic: string` en `Tenancy\Data` (Tenancy porque Messaging, WorkerAccess y Recruitment ya dependen de Tenancy, y Tenancy guarda los temas de la empresa): `Attendance='attendance'`, `Leave='leave'`, `Expenses='expenses'`, `Approvals='approvals'`, `Documents='documents'`, `SurveyResults='survey_results'`, `Wellbeing='wellbeing'`, `Onboarding='onboarding'`, `Recruitment='recruitment'`, `SurveyInvitations='survey_invitations'`; `label(): string` (Asistencia, Vacaciones, Gastos, Le toca aprobar, Documentos y políticas, Encuestas (resultados), Bienestar, Nuevo ingreso, Reclutamiento (candidatos), Invitaciones a encuestas); `personMayMute(): bool` (true solo Attendance, Leave, Expenses, SurveyResults).
- `TemplateDefinition` suma `public ?NoticeTopic $topic = null, public bool $mandatory = false`.
- `final readonly class NoticeTemplate { public function __construct(public string $key, public NoticeTopic $topic, public bool $mandatory, public bool $enabled) {} }`; `TemplateCatalog::notice(string $key): NoticeTemplate` lanza `InvalidArgumentException` si la plantilla no tiene tema.

- [ ] **Step 1:** Tests: la tabla «Temas» del diseño, plantilla por plantilla, como dataset de los 17 avisos del portal (`notice('attendance_dispute_answered_v1')->mandatory` true; `leave_decision_v1` false…); `it('gives every notice of the portal a topic')`; `it('leaves access and invitations out of the topics')` (`worker_invite_v2`, `access_link_v1`, `survey_invite_v1` → `notice()` lanza). Las invitaciones de encuesta no llevan tema en el registro: su tema `SurveyInvitations` lo pasa quien enruta (Tarea 10).
- [ ] **Step 2:** `php artisan test --compact --filter='NoticeTopicTest|TemplateCatalogTest'` → FAIL (`NoticeTopic` no existe).
- [ ] **Step 3:** Implementar: `notice()` del registro recibe `NoticeTopic $topic, bool $mandatory = false`.
- [ ] **Step 4:** `php artisan test --compact --filter='NoticeTopicTest|TemplateCatalogTest|TemplateRegistryTest'` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Cada plantilla de aviso declara su tema y si es obligatoria"`

### Task 6a: Registrar las plantillas que ya están en Meta

Sin puerta: se mandaron el 2026-11-28.

**Files:**
- Modify: `TemplateRegistry.php` (`EXAMPLES`, grupos nuevos `expenses()`, `onboarding()`, `candidates()`, y los recordatorios en `surveys()`), `tests/Unit/Messaging/TemplateRegistryTest.php` (catálogo escrito, líneas ~98–160), `tests/Feature/Messaging/ExportTemplatesTest.php`

**Interfaces:**
- Produces (texto, botones y tema según el levantamiento §D, §E, §F y la tabla «Temas»): `expense_to_approve_v1` (Approvals) · `expense_rejected_v1, expense_advance_released_v1, expense_approved_v1, expense_paid_v1, expense_settled_v1, expense_receipt_rejected_v1, expense_proof_due_v1` (Expenses) · `expense_proof_overdue_v1, expense_return_due_v1` (Expenses, obligatorias) · `onboarding_documents_v1, onboarding_documents_reminder_v1, onboarding_document_rejected_v1, contract_to_acknowledge_v1, first_day_reminder_v1` (Onboarding) · `application_update_v1, interview_scheduled_v1, interview_rescheduled_v1, interview_cancelled_v1, interview_reminder_v1, offer_sent_v1, offer_expiring_v1` (Recruitment) · `custom_survey_reminder_anonymous_v1, custom_survey_reminder_identified_v1, custom_survey_extended_v1` (botón al token de `surveys.respond.show`, sin tema).
- Botón de gastos, ingreso y candidatos: `notice()` (`/m/{{1}}`).
- `EXAMPLES` suma `monto`, `forma`, `cuantos`, `vacante`, `hora`.

- [ ] **Step 1: Leer lo enviado.** `whatsapp_biz_list_templates` y `whatsapp_biz_get_template` (business `378046832777399`, WABA `2209506663278421`, solo lectura): el ejemplo de cada variable nueva y la URL del botón de las plantillas de gastos, ingreso y candidatos. Si una URL no es `…/m/{{1}}`, parar y reportar al orquestador (la Tarea 21 depende de eso). Si una variable tiene ejemplos distintos en dos plantillas, `template()` recibe `array $examples = []` que manda sobre `EXAMPLES` para esa plantilla (no se inventa ninguno).
- [ ] **Step 2:** Tests: el catálogo escrito del test suma cada plantilla con su texto palabra por palabra, pie y botones; el dataset de temas de la Tarea 5 suma las nuevas (`expense_proof_overdue_v1` y `expense_return_due_v1` obligatorias); `it('gives the examples Meta was shown')` por variable; ExportTemplates: `it('exports an expense notice with the short address')`.
- [ ] **Step 3:** `php artisan test --compact --filter='TemplateRegistryTest|ExportTemplatesTest'` → FAIL (`Unknown WhatsApp template [expense_paid_v1]`).
- [ ] **Step 4:** Registrar.
- [ ] **Step 5:** Mismo comando → PASS; Pint; PHPStan.
- [ ] **Step 6:** `git commit -m "El registro trae las plantillas de gastos, ingreso, candidatos y recordatorios de encuestas"`

### Task 6b: Registrar las siete `_v2`

Depende de la Tarea 1.

**Files:** los mismos que la 6a.

**Interfaces:**
- Produces: `trauma_invite_v2` (invitación, sin tema, botones de `trauma_invite_v1`), `leave_days_granted_v2, support_waiting_v2, telework_invite_v2, telework_reminder_v2, seating_questions_v2, engagement_feedback_v2` (avisos con el tema, la obligatoriedad y los botones de su `_v1`); todas `Utility`, pie `Humetría`, textos aprobados.

- [ ] **Step 1:** Tests: `it('registers the seven _v2 as UTILITY with the topic of their _v1')`; el catálogo escrito suma sus textos aprobados.
- [ ] **Step 2:** `php artisan test --compact --filter=TemplateRegistryTest` → FAIL (`Unknown WhatsApp template [leave_days_granted_v2]`).
- [ ] **Step 3:** Registrar.
- [ ] **Step 4:** Mismo comando → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "El registro trae las siete _v2 redactadas como UTILITY"`

### Task 7: Temas de la empresa (Tenancy, datos y contrato)

**Files:**
- Create: `database/migrations/2027_02_18_100000_create_company_notice_topics_table.php`, `app/Modules/Tenancy/Models/TenantNoticeTopic.php`, `database/factories/Tenancy/TenantNoticeTopicFactory.php`, `app/Modules/Tenancy/Data/NoticeTopicSetting.php`, `app/Modules/Tenancy/Contracts/CompanyNoticeTopics.php`, `app/Modules/Tenancy/Support/EloquentCompanyNoticeTopics.php`, `app/Modules/Tenancy/Actions/SaveNoticeTopics.php`
- Modify: `TenancyServiceProvider.php`, `tests/Feature/TenantScopedModelsTest.php`, `tests/Unit/AuditEventLabelsTest.php` (etiqueta)
- Test: `tests/Feature/Tenancy/CompanyNoticeTopicsTest.php`

**Interfaces:**
- Tabla `company_notice_topics`: `id` uuid, `tenant_id` FK restrict, `topic` string, `whatsapp_enabled` bool, `person_can_mute` bool, timestamps; `unique(tenant_id, topic)`.
- `final readonly class NoticeTopicSetting { public function __construct(public NoticeTopic $topic, public bool $whatsAppEnabled, public bool $personCanMute) {} }`
- `interface CompanyNoticeTopics { /** @return array<string, NoticeTopicSetting> todos los temas, por valor */ public function settings(string $tenantId): array; }` — sin fila: `whatsAppEnabled` true y `personCanMute = $topic->personMayMute()` (decisión 4). Sirve cualquier empresa por id (jobs).
- `SaveNoticeTopics::handle(string $tenantId, array $settings, ?int $userId): void` (`list<NoticeTopicSetting>`); `personCanMute` se fuerza a false si `! personMayMute()`; bitácora `tenancy.notice_topics_saved` con los temas que cambiaron (`[topic => ['whatsapp' => bool, 'person_can_mute' => bool]]`); log `tenancy.notice_topics_saved` con cuántos cambiaron.

- [ ] **Step 1:** Tests: `it('turns every topic on by default')`; `it('keeps what the owner saved')`; `it('never lets a person mute a topic that does not allow it')` (Approvals con `personCanMute` true se guarda false); `it('audits only the topics that changed')`; `it('does not read another company')` (A guarda, B ve los valores por omisión); fila en `TenantScopedModelsTest`.
- [ ] **Step 2:** `php artisan test --compact --filter=CompanyNoticeTopicsTest` → FAIL (la tabla `company_notice_topics` no existe).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact --filter='CompanyNoticeTopicsTest|TenantScopedModelsTest|AuditEventLabelsTest|ActionsLogTest'` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Tenancy guarda por tema si la empresa avisa por WhatsApp y si la persona puede apagarlo"`

### Task 8: Silencios de la persona (WorkerAccess, datos y contrato)

**Files:**
- Create: `database/migrations/2027_02_18_110000_create_worker_notice_mutes_table.php`, `app/Modules/WorkerAccess/Models/NoticeMute.php`, `database/factories/WorkerAccess/NoticeMuteFactory.php`, `app/Modules/WorkerAccess/Contracts/NoticeMutes.php`, `app/Modules/WorkerAccess/Support/EloquentNoticeMutes.php`, `app/Modules/WorkerAccess/Actions/SaveNoticeMutes.php`
- Modify: `WorkerAccessServiceProvider.php`, `TenantScopedModelsTest.php`
- Test: `tests/Feature/WorkerAccess/NoticeMutesTest.php`

**Interfaces:**
- Tabla `worker_notice_mutes`: `id` uuid, `tenant_id`, `employee_id`, `topic`, `created_at`; FK compuesta `(employee_id, tenant_id)` → `employees(id, tenant_id)` con `cascadeOnDelete` (como `worker_access_states`, que usa restrict: aquí cascade porque el silencio no sobrevive a la persona); `unique(tenant_id, employee_id, topic)`. Solo filas de temas apagados.
- `interface NoticeMutes { /** @return list<NoticeTopic> */ public function mutedTopics(string $employeeId): array; /** @return array<string, int> tema => personas, empresa actual */ public function counts(): array; }`
- `SaveNoticeMutes::handle(string $employeeId, array $muted): void` (`list<NoticeTopic>`): reemplaza las filas; ignora temas con `! personMayMute()` o con `personCanMute` false en la empresa; log `worker_access.notice_preferences_saved` con `muted` (cuántos).

- [ ] **Step 1:** Tests: guarda y reemplaza; ignora Approvals; ignora un tema que la empresa no deja apagar; `counts()` cuenta personas por tema; aislamiento A/B.
- [ ] **Step 2:** `php artisan test --compact --filter=NoticeMutesTest` → FAIL (la tabla `worker_notice_mutes` no existe).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact --filter='NoticeMutesTest|TenantScopedModelsTest'` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "WorkerAccess guarda los temas de avisos que la persona apagó"`

### Task 9: Cupo de avisos al 80 %

**Files:**
- Modify: `app/Modules/Billing/Support/CounterHold.php`, `app/Modules/Billing/Contracts/WhatsAppQuota.php`, `app/Modules/Billing/Support/LedgerWhatsAppQuota.php`
- Test: `tests/Feature/Billing/WhatsAppMeterTest.php`

**Interfaces:**
- `CounterHold::take(string $tenantId, string $meter, int $count, int $limit, ?int $ceiling = null): ?int` — la condición usa `$ceiling ?? $limit`; la columna `quota` sigue recibiendo `$limit`.
- `WhatsAppQuota::NOTICE_PERCENT = 80`; `tryReserve(int $count, int $percent = 100): bool` → techo `intdiv($limit * $percent, 100)`. `reserve()` no cambia.

- [ ] **Step 1:** Tests (Review Focus 3): con plan de 1000 y 799 usados, `tryReserve(1, 80)` true; con 800, false y `UsageCounter->quota` sigue 1000; `tryReserve(1)` con 800 sigue true; con tope del dueño de 500, el techo es 400; la demo siempre true.
- [ ] **Step 2:** `php artisan test --compact --filter=WhatsAppMeterTest` → FAIL (`tryReserve` no acepta porcentaje).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** Mismo comando → PASS; Pint; PHPStan sobre Billing.
- [ ] **Step 5:** `git commit -m "Los avisos solo usan el WhatsApp del mes hasta el 80 % del cupo"`

### Task 10: `ChannelPicker` recibe el tema

**Files:**
- Modify: `app/Modules/Messaging/Contracts/ChannelPicker.php`, `app/Modules/Messaging/Support/ChannelRules.php`, `app/Modules/Campaigns/Notifications/SurveyInvitation.php`, `app/Modules/Engagement/Notifications/SurveyInvitation.php`, `app/Modules/Surveys/Notifications/SurveyInvitation.php`
- Test: `tests/Feature/Messaging/ChannelTopicsTest.php`

**Interfaces:**
- `route(?string $email, ?string $mobile, bool $whatsAppAllowed = true, ?NoticeTopic $topic = null): array` — con tema, WhatsApp solo si `CompanyNoticeTopics::settings()[$topic->value]->whatsAppEnabled`; se carga una vez por empresa en `load()`.
- Las tres invitaciones pasan `NoticeTopic::SurveyInvitations`. Campaigns pasa además `whatsAppAllowed` falso para `trauma_invite_v2` mientras `TemplateCatalog::enabled()` diga que no (Tarea 13).

- [ ] **Step 1:** Tests: empresa con «Invitaciones a encuestas» apagado → `route('a@x', '+52…', true, SurveyInvitations)` solo `mail`; con el tema encendido, igual que hoy; sin tema, igual que hoy; un lanzamiento NOM-035 en esa empresa invita por correo y no reserva WhatsApp.
- [ ] **Step 2:** `php artisan test --compact --filter=ChannelTopicsTest` → FAIL (`route()` no recibe tema y el WhatsApp sale).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact --filter='ChannelTopicsTest|DemoChannelRulesTest|ChannelRules'` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Una empresa que apagó las invitaciones por WhatsApp las manda por correo"`

### Task 11: Mecánica nueva de `PortalNotices` y los 17 avisos del portal

Un solo commit: el contrato cambia a `void` y sus 17 usos con él, para que el árbol quede en verde.

**Files:**
- Modify: `app/Modules/WorkerAccess/Contracts/PortalNotices.php`, `app/Modules/WorkerAccess/Support/PortalNoticeSender.php`, `app/Modules/WorkerAccess/Listeners/AnnounceUndeliveredNotice.php` (solo `worker_access.notice_undelivered`)
- Modify (correo primero, luego `$notices->send(...)`; se quita `$mailOnly` y su variante de `uniqueId`): Attendance `Jobs/{SendCorrectionAnswer,SendDisputeAnswer,SendMarkCorrected,SendMissingExit,SendWeekToConfirm}.php`; Disclosure `Jobs/SendPolicyReminder.php`; Engagement `Jobs/SendFeedbackPublished.php`; Leave `Jobs/{RequestDecided,RequestToDecide,SendDaysExpiring,SendDaysGranted}.php`; Results `Jobs/SendSupportNotice.php`; Seating `Jobs/{SendRisksToConfirm,SendStandingQuestions}.php`; Telework `Jobs/{SendNoticeAnswer,SendPortalInvitation,SendPortalReminder}.php`
- Delete: `app/Modules/WorkerAccess/Events/PortalNoticeUndelivered.php` y los `Listeners/MailUndeliveredNotice.php` de Attendance, Disclosure, Engagement, Leave, Results, Seating y Telework, con su registro en cada provider.
- Tests: `tests/Feature/WorkerAccess/PortalNoticesTest.php`, `tests/Feature/Messaging/DemoChannelRulesTest.php`, `tests/Feature/{Attendance,Disclosure,Engagement,Leave,Results,Seating,Telework}/WhatsAppNoticesTest.php`, `tests/Feature/Attendance/{DisputeAnswered,MarkCorrected,MissingExit,WeekToConfirm}NoticeTest.php`, `tests/Feature/Leave/DaysNoticesTest.php`

**Interfaces:**
- `interface PortalNotices { public function send(PortalNotice $notice): void; public function reachesByWhatsApp(string $employeeId, ?string $mobile, string $template): bool; }` — el módulo manda su correo siempre, aparte.
- Reglas de `send()` en orden, la primera que falla deja `worker_access.notice_whatsapp_skipped` con `template` y `reason`: persona activa (`inactive`); `TemplateCatalog::notice()->enabled` (`template_disabled`); `ChannelPicker::route(null, $mobile, true, $topic)` trae `whatsapp` — empresa abierta, tema encendido, celular alcanzable sin STOP (`closed`); si no es obligatoria y la empresa permite silenciar el tema, que la persona no lo haya apagado (`muted`); `WhatsAppQuota::tryReserve(1, WhatsAppQuota::NOTICE_PERCENT)` (`quota`). `reachesByWhatsApp` aplica las mismas reglas sin el cupo.
- El orden de `CompanyChannels` deja de importar: el correo nunca pasa por aquí. Cada job: `if ($person->email !== null) { Notification::route('mail', …)->notify(…); } $notices->send(new PortalNotice(...));` — las notificaciones de correo de estos jobs no van en cola, así que una falla del correo lanza antes de encolar el WhatsApp.

- [ ] **Step 1: Tests del remitente** (reescriben los del contrato viejo, decisión 1): `it('queues the WhatsApp of a notice whatever channel the company put first')`; `it('skips the WhatsApp of a muted topic and logs why')`; `it('sends a mandatory notice to a person who muted its topic')` (`attendance_dispute_answered_v1`); `it('ignores a mute once the company no longer lets people mute the topic')` (Review Focus 2); `it('skips a topic the company turned off')`; `it('skips at 80 % of the month')`; `it('logs and sends nothing when the person cannot be reached')` (Review Focus 4, sin excepción); `it('never logs the mobile')`. Demo: `it('respects a person's mute in the demo')`.
- [ ] **Step 2: Tests de los módulos** (cambian por la decisión 1; el commit lo dice): en cada `WhatsAppNoticesTest`, «a person reached by WhatsApp gets the mail too»; los de «mails it when the WhatsApp fails» pasan a «a failed WhatsApp mails nothing more: the mail already went»; `it('queues one WhatsApp when the mail fails and the job retries')` en `tests/Feature/Leave/WhatsAppNoticesTest.php` (Review Focus 1: el envío del correo lanza en el primer intento —`Mail` con un transporte que falla una vez— y tras el reintento hay un solo `SentNotice`).
- [ ] **Step 3:** `php artisan test --compact` sobre los archivos de test listados → FAIL (`send()` devuelve la dirección; los jobs no mandan correo a quien va por WhatsApp).
- [ ] **Step 4:** Implementar remitente, contrato, jobs y borrados.
- [ ] **Step 5:** Mismos tests → PASS; `vendor/bin/phpstan analyse app/Modules` → `[OK] No errors`; Pint.
- [ ] **Step 6:** `git commit -m "Todo aviso del portal sale por correo y además por WhatsApp según tema, silencio y cupo; el WhatsApp fallido ya no pide correo"`

### Task 12: Repartos antes de despachar

**Files:**
- Modify: `app/Modules/Disclosure/Actions/RequestAcknowledgments.php`, `app/Modules/Disclosure/Jobs/SendPolicyReminder.php`, `app/Modules/Seating/Actions/RequestAcknowledgmentsForCenter.php`, `app/Modules/Telework/Actions/RequestAcknowledgements.php`, `app/Modules/Telework/Jobs/SendPortalReminder.php`, `app/Modules/Telework/Actions/RegisterAspirant.php`
- Test: `tests/Feature/Disclosure/RequestAcknowledgmentsTest.php`, `tests/Feature/Disclosure/SendPolicyReminderTest.php`, `tests/Feature/Seating/AcknowledgmentsTest.php`, `tests/Feature/Telework/AcknowledgementsTest.php`, `tests/Feature/Telework/RegisterAspirantTest.php`

**Interfaces:**
- Dejan `ChannelPicker` y usan `PortalNotices::reachesByWhatsApp($person->id, $person->mobile, <TEMPLATE del job>)`.
- Disclosure y Telework reservan `MailQuota` por **todos** los que tienen correo; si no alcanza, los que el WhatsApp alcanza reciben el job con `mail: false` y el resto nada (`disclosure.acknowledgment_mail_withheld` igual). `SendPolicyReminder::remind(string $tenantId, string $employeeId, bool $mail = true)`; `SendPortalReminder` suma `bool $mail = true` al final.
- `RegisterAspirant`: despacha si tiene correo o si `reachesByWhatsApp`.

- [ ] **Step 1:** Tests: con cupo de correo agotado, la persona con WhatsApp recibe el WhatsApp sin correo y la de solo correo no recibe job; con cupo, quien tiene ambos recibe los dos; el conteo reservado de correo es el de quienes tienen correo.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Disclosure/RequestAcknowledgmentsTest.php tests/Feature/Disclosure/SendPolicyReminderTest.php tests/Feature/Seating/AcknowledgmentsTest.php tests/Feature/Telework/AcknowledgementsTest.php tests/Feature/Telework/RegisterAspirantTest.php` → FAIL (con el cupo de correo agotado nadie recibe el job).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Disclosure/RequestAcknowledgmentsTest.php tests/Feature/Disclosure/SendPolicyReminderTest.php tests/Feature/Seating/AcknowledgmentsTest.php tests/Feature/Telework/AcknowledgementsTest.php tests/Feature/Telework/RegisterAspirantTest.php` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Los acuses reparten correo y WhatsApp con la misma regla de los avisos"`

### Task 13: Los avisos MARKETING pasan a `_v2`

Depende de la Tarea 6b.

**Files:**
- Modify: `TEMPLATE` de `Leave/Jobs/SendDaysGranted.php`, `Results/Jobs/SendSupportNotice.php`, `Telework/Jobs/SendPortalInvitation.php`, `Telework/Jobs/SendPortalReminder.php`, `Seating/Jobs/SendStandingQuestions.php`, `Engagement/Jobs/SendFeedbackPublished.php` → su `_v2`; `app/Modules/Campaigns/Enums/SurveyEmail.php` (`Trauma` → `trauma_invite_v2`) y la invitación de Campaigns (`whatsAppAllowed` con `TemplateCatalog::enabled($template)`).
- Test: `tests/Feature/{Leave,Results,Telework,Seating,Engagement}/WhatsAppNoticesTest.php`, `tests/Feature/Campaigns/WhatsAppInvitationsTest.php`

- [ ] **Step 1:** Tests: cada aviso encola su `_v2` cuando está en la lista; sin ella sale solo por correo con `reason: template_disabled`; la invitación traumática va por correo mientras `trauma_invite_v2` no esté habilitada y por WhatsApp cuando sí.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/{Leave,Results,Telework,Seating,Engagement}/WhatsAppNoticesTest.php tests/Feature/Campaigns/WhatsAppInvitationsTest.php` → FAIL (se encola la `_v1`).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/{Leave,Results,Telework,Seating,Engagement}/WhatsAppNoticesTest.php tests/Feature/Campaigns/WhatsAppInvitationsTest.php` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Los siete avisos que Meta tomó como MARKETING mandan su _v2 en cuanto Victor la habilita"`

### Task 14: `BusinessDays` al kernel

**Files:**
- Move: `app/Modules/Expenses/Support/BusinessDays.php` → `app/Support/BusinessDays.php` (namespace `App\Support`); actualizar sus usos en Expenses y su test.

- [ ] **Step 1:** `git mv` y renombrar el namespace; su test unitario se mueve con él (mismo contenido).
- [ ] **Step 2:** `php artisan test --compact --filter=BusinessDays` → PASS; `vendor/bin/phpstan analyse app/Support app/Modules/Expenses` → OK.
- [ ] **Step 3:** `git commit -m "Los días hábiles pasan al kernel: Reclutamiento e Ingreso también los cuentan"`

### Task 15: Gastos — los avisos de hoy también por WhatsApp

**Files:**
- Modify primero: `docs/normas/gastos/criterios.md` (avisos: «por correo y por WhatsApp cuando la empresa y la persona lo tienen encendido»), `app/Modules/Expenses/README.md`
- Modify: `app/Modules/Expenses/Jobs/{ExpenseToApprove,ExpenseDecided,ExpenseProofReminder,ExpenseReceiptRejected}.php`, `app/Modules/Expenses/Support/ExpenseNotifier.php`, `app/Modules/Expenses/Actions/RouteRequests.php`
- Test: `tests/Feature/Expenses/WhatsAppNoticesTest.php`

**Interfaces:**
- Consumes: `PortalNotices::send()`; `PortalNotice::day()`; `App\Support\Mxn::text(int $cents)` para `{{monto}}`.
- Lo que despacha la rutina nocturna (`expenses:route-requests`, 00:50) espera a la mañana, como `Leave/Actions/GrantEntitlements`: `ExpenseNotifier::proofDueSoon()` y `overdue()` despachan con `->delay(PortalNotice::morning(config()->string('app.display_timezone')))`, y `ExpenseNotifier::moved(ExpenseRequest $request, bool $overnight = false)` lo hace cuando `Actions/RouteRequests.php` (línea ~253) pasa `true`.
- Patrón `Leave/Jobs/RequestToDecide`: correo si hay correo, luego el aviso; sin correo ya no regresan antes del WhatsApp. Botón: `portal.expenses.team.show` (jefe) o `portal.expenses.show` (persona).
- Parámetros (orden del texto): to_approve `[empresa, monto]`; rejected `[empresa, monto]`; advance_released `[empresa, Mxn(released_cents), day(proof_due_on)]`; approved (reembolso) `[empresa, Mxn(ProofClosing::toPay)]`; proof_due `[Mxn(released ?? amount), empresa, day(proof_due_on)]`; proof_overdue `[monto, empresa]`; receipt_rejected `[empresa]`. `subjectId` = id de la solicitud (de la partida en receipt_rejected).

- [ ] **Step 1:** Tests: cada caso encola su plantilla con sus parámetros exactos; la persona sin correo recibe el WhatsApp; un jefe que ya no tiene el paso no recibe nada; `it('holds the reminders of the nightly routine until 8 in the morning')` (con `setTestNow` a las 00:50, el job queda con retraso hasta las 08:00 de México).
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Expenses/WhatsAppNoticesTest.php` → FAIL (no se encola ningún `SentNotice`).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Expenses` acotado a los archivos tocados → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Gastos avisa por WhatsApp además del correo"`

### Task 16: Gastos — pagado, por devolver y liquidado

**Files:**
- Modify primero: `docs/normas/gastos/criterios.md` (aviso de pago y de saldo a devolver a la persona)
- Modify: `app/Modules/Expenses/Actions/MarkPaid.php` (llama a `ExpenseNotifier::moved()`), `ExpenseNotifier.php` (`Settled` de reembolso → `ExpenseDecided`; `cancelledOwing` además despacha `ExpenseReturnDue`), `Jobs/ExpenseDecided.php`, `Notifications/ExpenseDecided.php` (texto de «pagado», en el tono del correo actual)
- Create: `app/Modules/Expenses/Jobs/ExpenseReturnDue.php`, `app/Modules/Expenses/Notifications/ExpenseReturnDue.php`; entrada en `MailJobRetriesTest`
- Test: `tests/Feature/Expenses/WhatsAppNoticesTest.php`, `tests/Feature/Expenses/AccountingDecisionsTest.php`

**Interfaces:**
- `ExpenseReturnDue(string $tenantId, string $requestId)`: si sigue `Approved` y `ProofClosing::owed() > 0`, correo y `expense_return_due_v1 [Mxn(owed), empresa]`.
- `ExpenseDecided`: `Approved` de anticipo con saldo → `expense_return_due_v1`; `Settled` de reembolso → `expense_paid_v1 [empresa, Mxn(toPay)]`; `Settled` de anticipo → `expense_settled_v1 [Mxn(released), empresa, forma]` con `forma` = `overdue_resolution`: Returned «devolución», Payroll «descuento por nómina», Income «registro como ingreso»; sin resolución, `returned_cents > 0` «devolución», si no «comprobación completa».
- Log de `MarkPaid` sin cambio; el aviso sale después del commit.

- [ ] **Step 1:** Tests: marcar pagado manda correo y `expense_paid_v1`; cancelar debiendo avisa a contabilidad (como hoy) y a la persona; las cuatro formas de liquidar dan su `forma`.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Expenses/WhatsAppNoticesTest.php tests/Feature/Expenses/AccountingDecisionsTest.php` → FAIL (`MarkPaid` no avisa).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Expenses/WhatsAppNoticesTest.php tests/Feature/Expenses/AccountingDecisionsTest.php` → PASS; `MailJobRetriesTest` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Gastos avisa a la persona cuando su reembolso se paga, cuando debe devolver y cómo se liquidó su anticipo"`

### Task 17: Encuestas personalizadas — recordatorio y ampliación por WhatsApp

**Files:**
- Modify: `app/Modules/Surveys/Notifications/SurveyInvitation.php`, `app/Modules/Surveys/Jobs/SendInvitations.php`, `app/Modules/Surveys/Actions/QueueInvitations.php`, `app/Modules/Surveys/Actions/ExtendApplication.php`, `app/Modules/Surveys/Support/SurveyInvitationLinks.php`, `app/Modules/Surveys/Support/InvitationComposer.php`
- Test: `tests/Feature/Surveys/ReminderChannelsTest.php`, `tests/Feature/Surveys/ApplicationsTest.php` (ampliar)

**Interfaces:**
- `enum SurveyMessage: string { case Invitation = 'invitation'; case Reminder = 'reminder'; case Extended = 'extended'; }` en `app/Modules/Surveys/Enums/`.
- `QueueInvitations::handle(Application $application, bool $mustFit = true, SurveyMessage $message = SurveyMessage::Invitation): int`; `SendInvitations` lleva el mensaje y pone en la `InvitationReference` la plantilla (`custom_survey_reminder_{mode}_v1`, `custom_survey_extended_v1`), mismo token.
- `SurveyInvitation::routes(RosterEntry $person, bool $reminder, ?string $invitedVia = null)`: un recordatorio o ampliación va por WhatsApp solo a quien fue invitado por WhatsApp y si su plantilla está habilitada; tema `SurveyInvitations`.
- `ExtendApplication` encola `SurveyMessage::Extended` para quien no ha contestado, después del commit, sin pedir cupo entero (`mustFit: false`). Log `surveys.application_extended` igual.

- [ ] **Step 1:** Tests: recordar a quien fue invitado por WhatsApp encola `custom_survey_reminder_anonymous_v1` con el mismo enlace; a quien fue por correo, correo; ampliar avisa a pendientes y no a quien contestó; la respuesta sigue sin ligarse (`tests/Feature/Surveys/*Privacy*` en verde).
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Surveys/ReminderChannelsTest.php tests/Feature/Surveys/ApplicationsTest.php` → FAIL (el recordatorio no va por WhatsApp).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Surveys` acotado → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Encuestas recuerda y avisa la ampliación por WhatsApp a quien invitó por WhatsApp, con su mismo enlace"`

### Task 18: Nuevo ingreso — rechazo, contrato y documentos al abrir

**Files:**
- Modify primero: `docs/normas/reclutamiento/criterios.md` (sección nueva «E. Avisos de ingreso»: documentos al abrir el expediente, después de la invitación al portal)
- Modify: `app/Modules/Onboarding/Jobs/SendDocumentRejected.php`, `app/Modules/Onboarding/Jobs/SendContractAcknowledgementRequest.php`, `app/Modules/Onboarding/Actions/OpenOnboardingFile.php`
- Create: `app/Modules/Onboarding/Jobs/SendOnboardingDocuments.php`, `app/Modules/Onboarding/Notifications/OnboardingDocumentsRequested.php`; entrada en `MailJobRetriesTest`
- Test: `tests/Feature/Onboarding/WhatsAppNoticesTest.php`

**Interfaces:**
- Botón: `portal.onboarding.show`. `onboarding_document_rejected_v1 [empresa]`, `contract_to_acknowledge_v1 [empresa]`, `onboarding_documents_v1 [empresa]`.
- `OpenOnboardingFile` despacha `SendOnboardingDocuments(tenantId, fileId)` al abrir, con `->delay(now()->addMinutes(5))`: en una contratación, la invitación al portal (que `HireApplicant` encola en la misma petición) sale antes. WorkerAccess no publica un evento de invitación y no hace falta uno.
- Quien Organization deja fuera del `Roster` (un padrón sindical incompleto, sin género o centro) recibe solo correo: `PortalNoticeSender` lee el `Roster` y `Newcomers` no expone el celular (a propósito). Va en el README de Ingreso.

- [ ] **Step 1:** Tests: abrir un expediente encola el job con retraso y manda correo y `onboarding_documents_v1`; un expediente ya completo al correr no avisa; documento rechazado y contrato por acusar encolan su plantilla.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Onboarding/WhatsAppNoticesTest.php` → FAIL (`SendOnboardingDocuments` no existe).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Onboarding/WhatsAppNoticesTest.php` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Ingreso avisa por WhatsApp los documentos, su rechazo y el contrato por acusar"`

### Task 19: Nuevo ingreso — recordatorios diarios

**Files:**
- Modify primero: `docs/normas/reclutamiento/criterios.md` §E (cada 3 días hábiles, máximo 2; el día hábil anterior al primer día)
- Create: `database/migrations/2027_02_18_120000_add_reminders_to_onboarding_files.php` (`documents_reminders` smallint default 0, `documents_reminded_at` timestampTz null, `first_day_reminded_at` timestampTz null), `app/Modules/Onboarding/Actions/RemindNewcomers.php`, `Jobs/SendDocumentsReminder.php`, `Jobs/SendFirstDayReminder.php`, `Notifications/OnboardingDocumentsReminder.php`, `Notifications/FirstDayReminder.php`
- Modify: `routes/console.php` (`onboarding:remind-newcomers` y su `Schedule` `dailyAt('08:30')` en `app.display_timezone`), `MailJobRetriesTest`
- Test: `tests/Feature/Onboarding/RemindNewcomersTest.php`

**Interfaces:**
- `RemindNewcomers::handle(): int` (todas las empresas con Ingreso, como `GrantEntitlements`): documentos pendientes y `BusinessDays::add(documents_reminded_at ?? created_at, 3) <= hoy` y `documents_reminders < 2` → `SendDocumentsReminder` (`onboarding_documents_reminder_v1 [cuantos, empresa]`); `FirstDay::of()` con `startsOn` = siguiente día hábil y `first_day_reminded_at` null → `SendFirstDayReminder` (`first_day_reminder_v1 [empresa, day(startsOn)]`). Marca antes de despachar; log `onboarding.newcomers_reminded` con conteos.

- [ ] **Step 1:** Tests con `Carbon::setTestNow`: el tercer día hábil recuerda, el segundo no; un tercer recordatorio nunca sale; sin pendientes no recuerda; viernes recuerda un primer día del lunes; correr dos veces el mismo día no duplica.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Onboarding/RemindNewcomersTest.php` → FAIL (`RemindNewcomers` no existe).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Onboarding/RemindNewcomersTest.php` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Ingreso recuerda los documentos pendientes y el primer día"`

### Task 20: Reclutamiento — consentimiento de WhatsApp del candidato

Depende de la Tarea 1 (casilla y párrafo).

**Files:**
- Modify primero: `docs/normas/reclutamiento/criterios.md` C-06 (casilla opcional sin marcar; RH no consiente por la persona; se acepta o retira en la página de seguimiento)
- Modify: `app/Modules/Recruitment/Enums/ConsentPurpose.php` (`WhatsApp = 'whatsapp'`), `Http/Requests/ApplyRequest.php` (`consent_whatsapp` nullable boolean), `Support/ApplicantData.php`, `Actions/Apply.php`, `Actions/MergeCandidates.php`, `Support/CandidateStatusPage.php`, `Http/Controllers/Public/CandidateStatusController.php`, `routes/recruitment-public.php`, `Support/RecruitmentDefaults.php` (párrafo del aviso de privacidad), `resources/js/components/recruitment/careers-apply-consents.tsx` (casilla), `resources/js/pages/recruitment/public/status.tsx` (interruptor; si pasa de 300 líneas, un componente `candidate-whatsapp-consent.tsx`), `lang/es/validation.php`
- Create: `app/Modules/Recruitment/Actions/SetWhatsAppConsent.php`, `app/Modules/Recruitment/Http/Requests/WhatsAppConsentRequest.php`
- Test: `tests/Feature/Recruitment/WhatsAppConsentTest.php`

**Interfaces:**
- Ruta `POST empleos/{company}/seguimiento/whatsapp` → `careers.status.whatsapp`, en el grupo con sesión del candidato junto a `careers.status.pool`.
- `SetWhatsAppConsent::handle(Candidate $candidate, bool $given): void` — da o revoca la fila `WhatsApp` con `notice_version` vigente; log `recruitment.whatsapp_consent_changed` con `given`.
- `MergeCandidates` conserva la fila `WhatsApp` más reciente (dada o revocada) de los dos.
- La página de seguimiento expone `whatsApp: {hasMobile: bool, given: bool}`.

- [ ] **Step 1:** Tests: postular con la casilla guarda el consentimiento; sin celular la casilla no guarda nada; `AddCandidateManually` nunca lo guarda; aceptar y retirar desde seguimiento; fusionar conserva el más reciente; la casilla y el párrafo con el texto aprobado.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Recruitment/WhatsAppConsentTest.php` → FAIL (`ConsentPurpose::WhatsApp` no existe).
- [ ] **Step 3:** Implementar (backend y la casilla/interruptor en sus componentes existentes).
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Recruitment/WhatsAppConsentTest.php` → PASS; `RouteSecurityTest`, `FormRequestAuthorizationTest` → PASS; Pint; PHPStan; `npm run types:check`.
- [ ] **Step 5:** `git commit -m "El candidato acepta o retira los avisos por WhatsApp; RH nunca lo acepta por él"`

### Task 21: Reclutamiento — envío al candidato y código corto

**Files:**
- Create: `database/migrations/2027_02_18_130000_create_recruitment_status_codes_table.php`, `database/migrations/2027_02_18_140000_create_recruitment_sent_notices_table.php`, `app/Modules/Recruitment/Models/CareersStatusCode.php`, `app/Modules/Recruitment/Models/SentCandidateNotice.php` (prunable como `SentNotice`), factories, `app/Modules/Recruitment/Contracts/CandidateStatusCodes.php`, `app/Modules/Recruitment/Support/EloquentCandidateStatusCodes.php`, `app/Modules/Recruitment/Support/CandidateWhatsApp.php`, `app/Modules/Recruitment/Support/CandidateNoticeLinks.php`, `app/Modules/Recruitment/Notifications/CandidateNoticeMessage.php`
- Modify: `app/Modules/Messaging/Data/InvitationReference.php` (`CANDIDATE_NOTICE = 'candidate_notice'`), `RecruitmentServiceProvider.php` (tag `InvitationLinks::TAG`), `app/Modules/WorkerAccess/Http/Controllers/NoticeLinkController.php`, `routes/console.php` (prune), `TenantScopedModelsTest`
- Test: `tests/Feature/Recruitment/CandidateWhatsAppTest.php`, `tests/Feature/WorkerAccess/NoticeLinkTest.php` (el que hoy prueba `/m/{code}`)

**Interfaces:**
- `recruitment_status_codes`: `tenant_id` unique, `code` unique (24, `Str::random`). Un código por empresa, como `PortalCode`: no dice nada de nadie.
- `interface CandidateStatusCodes { public function address(string $code): ?string; }` → `route('careers.status.show', $slug)`. `NoticeLinkController` busca `PortalCode` y, si no hay, este contrato; si ninguno, 404. (La URL del botón quedó fija en Meta como `/m/{{1}}`, que sirve WorkerAccess.)
- `CandidateWhatsApp::send(Candidate $candidate, string $template, array $parameters): void` (`list<string>`): consentimiento `WhatsApp` vigente, celular, `TemplateCatalog::enabled`, `ChannelPicker::route(null, $mobile, true, NoticeTopic::Recruitment)`, `WhatsAppQuota::tryReserve(1, NOTICE_PERCENT)`; si todo pasa, `SentCandidateNotice` y `Notification::route('whatsapp', …)->notify(new CandidateNoticeMessage($reference))`; si no, `recruitment.candidate_whatsapp_skipped` con `reason`.
- `CandidateNoticeLinks::whatsApp()` relee al correr: sin consentimiento vigente, candidato bloqueado o sin celular → null.

- [ ] **Step 1:** Tests: con consentimiento encola y reserva; sin él no; `/m/{code}` de un candidato lleva a `careers.status.show` de su empresa; un código desconocido 404; retirar el consentimiento con el WhatsApp en cola lo cierra sin cobro (Review Focus 5); aislamiento A/B.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Recruitment/CandidateWhatsAppTest.php tests/Feature/WorkerAccess/NoticeLinkTest.php` → FAIL (el `/m/{code}` de un candidato da 404).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Recruitment/CandidateWhatsAppTest.php tests/Feature/WorkerAccess/NoticeLinkTest.php` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Reclutamiento escribe por WhatsApp al candidato que lo aceptó, con un botón que lleva a su seguimiento"`

### Task 22: Reclutamiento — los avisos de hoy por WhatsApp

**Files:**
- Modify: `app/Modules/Recruitment/Jobs/{SendStageChanged,SendRejection,SendInterviewInvitation,SendOfferEmail}.php`
- Test: `tests/Feature/Recruitment/CandidateWhatsAppTest.php`

**Interfaces:**
- Después del correo: `SendStageChanged` y `SendRejection` → `application_update_v1 [vacante, empresa]` (el rechazo nunca dice que es rechazo); `SendInterviewInvitation` (solo `CANDIDATE`) → `sequence` 0 `interview_scheduled_v1 [empresa, vacante, día, hora]`, si no `interview_rescheduled_v1 [vacante, empresa, día, hora]`; `SendOfferEmail` → `offer_sent_v1 [empresa, vacante, day(expires_at)]` (sin vencimiento, no hay WhatsApp: la plantilla pide fecha). Hora `H:mm` en `app.display_timezone`.

- [ ] **Step 1:** Tests: cada job encola su plantilla con sus parámetros; un entrevistador nunca recibe WhatsApp.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Recruitment/CandidateWhatsAppTest.php` → FAIL (los jobs solo mandan correo).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Recruitment/CandidateWhatsAppTest.php` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Reclutamiento avisa por WhatsApp novedades, entrevistas y propuestas"`

### Task 23: Reclutamiento — cancelar entrevista

**Files:**
- Modify primero: `docs/normas/reclutamiento/criterios.md` (cancelar entrevista avisa al candidato y a los entrevistadores)
- Create: `database/migrations/2027_02_18_150000_add_cancelled_at_to_interviews.php`, `app/Modules/Recruitment/Actions/CancelInterview.php`, `Http/Requests/CancelInterviewRequest.php`, `Jobs/SendInterviewCancellation.php`, `Notifications/InterviewCancelled.php`
- Modify: `Http/Controllers/Panel/InterviewController.php` (`cancel`), `routes/recruitment.php` (`POST admin/{tenant}/recruitment/interviews/{interview}/cancel` → `tenant.recruitment.interviews.cancel`, junto a `…interviews.update`), `Support/IcsInvite.php` (`METHOD:CANCEL`, misma UID, `sequence + 1`), las lecturas de entrevistas que excluyen canceladas (`Support/PipelineBoard.php`, `Support/CandidateProfile.php`, `Support/HiringPortalPage.php`, `Support/HiringScope.php`), el botón «Cancelar entrevista» con `ConfirmDialog` en `resources/js/components/recruitment/candidate-interview-sheet.tsx`, `MailJobRetriesTest`, `AuditEventLabelsTest`
- Test: `tests/Feature/Recruitment/CancelInterviewTest.php`

**Interfaces:**
- `CancelInterview::handle(string $interviewId, int $by): void` — `cancelled_at`, `sequence + 1`, bitácora `recruitment.interview_cancelled`, log igual; `SendInterviewCancellation::toEveryone()` (mismo patrón que la invitación): candidato con correo + `interview_cancelled_v1 [empresa, vacante, día]`; entrevistadores solo correo con el ICS de cancelación (su calendario también la tenía: agregado al diseño, se reporta).
- Autorización igual que reprogramar (`InterviewRequest`).

- [ ] **Step 1:** Tests: cancelar avisa a todos con ICS `CANCEL`; una cancelada no se reprograma ni se cancela otra vez (422); otra empresa 404; sin permiso 403.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Recruitment/CancelInterviewTest.php` → FAIL (la ruta `tenant.recruitment.interviews.cancel` no existe).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Recruitment/CancelInterviewTest.php` → PASS; `RouteSecurityTest`, `FormRequestAuthorizationTest`; Pint; PHPStan; `npm run types:check`.
- [ ] **Step 5:** Navegador: el botón en claro, oscuro y 375 px (`visitPage` de la página de la vacante sigue en verde).
- [ ] **Step 6:** `git commit -m "RH cancela una entrevista y el candidato y los entrevistadores se enteran"`

### Task 24: Reclutamiento — recordatorios diarios

**Files:**
- Modify primero: `docs/normas/reclutamiento/criterios.md` (8:00 del día anterior; ofertas 2 días hábiles antes)
- Create: `database/migrations/2027_02_18_160000_add_reminded_at_to_interviews_and_offers.php` (`interviews.reminded_at`, `offers.expiry_reminded_at`), `app/Modules/Recruitment/Actions/RemindInterviews.php`, `Actions/RemindExpiringOffers.php`, `Jobs/SendInterviewReminder.php`, `Jobs/SendOfferExpiring.php`, `Notifications/InterviewReminder.php`, `Notifications/OfferExpiring.php`
- Modify: `routes/console.php` (`recruitment:remind-interviews` `dailyAt('08:00')`, `recruitment:remind-offers` `dailyAt('08:05')`, en `app.display_timezone`), `MailJobRetriesTest`
- Test: `tests/Feature/Recruitment/CandidateRemindersTest.php`

**Interfaces:**
- `RemindInterviews::handle(): int` — entrevistas no canceladas de mañana sin `reminded_at` → `interview_reminder_v1 [vacante, empresa, hora]` + correo.
- `RemindExpiringOffers::handle(): int` — ofertas `Sent` con `expires_at` en `BusinessDays::add(hoy, 2)` sin `expiry_reminded_at` → `offer_expiring_v1 [vacante, empresa, día]` + correo. Logs `recruitment.interviews_reminded`, `recruitment.offers_reminded`.

- [ ] **Step 1:** Tests: recuerda la de mañana, no la de hoy ni una cancelada; dos corridas no duplican; la oferta a 2 días hábiles sí y a 3 no; una oferta contestada no.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Recruitment/CandidateRemindersTest.php` → FAIL (`RemindInterviews` no existe).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Recruitment/CandidateRemindersTest.php` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Reclutamiento recuerda las entrevistas de mañana y las propuestas por vencer"`

### Task 25: Clima — invitación `engagement_invite_v2`

**Files:**
- Modify: `app/Modules/Engagement/Support/EngagementInvitationLinks.php`, `TemplateRegistry::forInvitation()` (`engagement_invitation`)
- Test: `tests/Feature/Engagement/WhatsAppInvitationsTest.php`, `tests/Unit/Messaging/TemplateRegistryTest.php`

- [ ] **Step 1:** Tests: con `engagement_invite_v2` habilitada, la invitación usa v2; sin ella, v1 (la que funciona hoy, para no apagar Clima mientras Victor no la enciende).
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Engagement/WhatsAppInvitationsTest.php` → FAIL (la invitación usa `engagement_invite_v1`).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Engagement/WhatsAppInvitationsTest.php` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Clima invita con engagement_invite_v2 en cuanto está habilitada"`

### Task 26: Consentimiento del dueño — texto, versión y respuestas

Depende de la Tarea 1.

**Files:**
- Modify: `config/whatsapp.php` (`consent.version` `2026-12-01`, `consent.text`, `replies`)
- Test: `tests/Feature/Tenancy/CompanyChannelsTest.php`, `tests/Feature/Messaging/ServiceReplyTest.php` (las respuestas)

- [ ] **Step 1:** Tests: el texto y las respuestas aprobadas; una empresa con la versión `2026-11-18` queda con WhatsApp cerrado (`ChannelRules`) y su formulario pide aceptar (`needsConsent`).
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Tenancy/CompanyChannelsTest.php tests/Feature/Messaging/ServiceReplyTest.php` → FAIL (versión y textos viejos).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Tenancy/CompanyChannelsTest.php tests/Feature/Messaging/ServiceReplyTest.php` → PASS; Pint.
- [ ] **Step 5:** `git commit -m "El texto que acepta el dueño cubre los avisos de trámites (versión 2026-12-01)"`

### Task 27: Consentimiento del dueño — pendiente y correo

Depende de la Tarea 1 (textos del pendiente y del correo).

**Files:**
- Create: `app/Modules/Tenancy/Support/WhatsAppConsentPending.php` (`PendingWork`), `app/Modules/Tenancy/Actions/AskOwnersToReaccept.php`, `app/Modules/Tenancy/Notifications/WhatsAppConsentChanged.php`, `database/migrations/2027_02_18_170000_add_consent_asked_version_to_tenant_channels.php`
- Modify: `app/Contracts/PendingWork.php` (`public const string COMPANY = 'company';` — una fuente de la empresa, no de un módulo), `app/Modules/Tenancy/Support/PendingInbox.php` (esa fuente no pide módulo; `TOOLS['company'] => 'channels'`), `app/Data/PendingItem.php` (docblock del `tool`), la etiqueta de la herramienta `channels` en `resources/js/lib/pending.ts`, `TenancyServiceProvider.php` (tag), `routes/console.php` (`tenancy:ask-whatsapp-consent`, `dailyAt('09:30')`), `app/Modules/Tenancy/Support/OwnerNotices.php` (`whatsAppConsentChanged(Tenant $tenant): void`, como `reactivated()`: sin job, el comando es el reintento)
- Test: `tests/Feature/Tenancy/WhatsAppConsentPendingTest.php`

**Interfaces:**
- Pendiente para quien tiene `manage-members`, cuando WhatsApp está encendido con otra versión; `href` a `tenant.channels.edit`.
- `AskOwnersToReaccept::handle(): int` — por empresa con WhatsApp encendido, versión distinta y `consent_asked_version` distinta de la vigente: correo al dueño (`OwnerNotices`), marca la versión; log `tenancy.whatsapp_consent_asked`. Dos corridas no mandan dos correos.

- [ ] **Step 1:** Tests: pendiente visible al dueño y no a RH; desaparece al aceptar; el correo sale una vez por empresa y versión; la demo no recibe correo.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Tenancy/WhatsAppConsentPendingTest.php` → FAIL (`WhatsAppConsentPending` no existe).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Tenancy/WhatsAppConsentPendingTest.php` → PASS; Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "El dueño ve en Pendientes y recibe un correo cuando WhatsApp queda en pausa por un texto nuevo"`

### Task 28: Pantalla de la empresa — «Avisos» en Canales

Depende de la Tarea 1 (banner) y de la aprobación del artefacto de diseño.

**Files:**
- Modify: `app/Modules/Tenancy/Http/Controllers/CompanyChannelsController.php` (props `noticeTopics`, `consentPaused`), `routes/company.php` (`PUT admin/{tenant}/channels/notices` → `tenant.channels.notices.update`), `app/Modules/Messaging/Contracts/DeliverySummary.php` + su implementación (`acceptedByTopicSince(CarbonImmutable $since): array<string, int>`), `resources/js/pages/tenancy/channels.tsx`, `resources/js/components/tenancy/channels-notices.tsx`, `lib/company-settings.ts` si la sección se nombra ahí, `lang/es/validation.php`
- Create: `app/Modules/Tenancy/Http/Requests/UpdateNoticeTopicsRequest.php`, `resources/js/components/tenancy/notice-topics-table.tsx`, `resources/js/components/tenancy/notice-topic-row.tsx`, `resources/js/types/notice-topics.ts`
- Test: `tests/Feature/Tenancy/NoticeTopicsScreenTest.php`, `tests/Browser/CompanyChannelsTest.php`

**Interfaces:**
- Prop por tema: `{topic, label, whatsAppEnabled, personCanMute, personMayMute, monthlyCostMicros, mutedCount}`. `monthlyCostMicros` = aceptados del tema en los últimos 30 días (`acceptedByTopicSince(now()->subDays(30))`) × `WhatsAppQuota::price('UTILITY')->micros`; la pantalla lo dice «aprox.» y «—» sin historial. `mutedCount` = `NoticeMutes::counts()` (solo conteos).
- Request: `authorize()` = `Gate::allows('manage-members')`; `topics` array con cada `NoticeTopic` una vez, `whatsapp_enabled` y `person_can_mute` booleanos; `toData(): list<NoticeTopicSetting>`.
- `consentPaused`: WhatsApp encendido con otra versión → banner del texto aprobado.

- [ ] **Step 1: Artefacto de diseño.** `Artifact` `action: quickstart`, `intent: design`, con el DS Humetría; parte de `channels.tsx` (tarjetas, tabla `muted`, interruptores) y muestra la tabla y el banner en claro, oscuro y 375 px. El orquestador manda el enlace a Victor; se construye lo aprobado.
- [ ] **Step 2:** Tests: props sin personas (`assertInertia` sin nombres ni celulares); guardar audita y redirige con toast; RH 403; otra empresa 404; un tema obligatorio no acepta `person_can_mute` true (se guarda false).
- [ ] **Step 3:** `php artisan test --compact tests/Feature/Tenancy/NoticeTopicsScreenTest.php` → FAIL (sin prop `noticeTopics` ni ruta `tenant.channels.notices.update`).
- [ ] **Step 4:** Implementar (backend, luego componentes ≤ 300 líneas cada uno).
- [ ] **Step 5:** `php artisan test --compact tests/Feature/Tenancy/NoticeTopicsScreenTest.php` → PASS; `RouteSecurityTest`, `FormRequestAuthorizationTest`, `npm run types:check`, `npm run check`; Pint; PHPStan.
- [ ] **Step 6: Navegador.** `composer test:browser -- --filter=CompanyChannelsTest` (requiere `npm run build`) → PASS; revisar a mano en claro, oscuro y 375/768/1024 px.
- [ ] **Step 7:** `git commit -m "El dueño elige en Canales qué temas avisan por WhatsApp y si su gente puede apagarlos"`

### Task 29: Pantalla de la persona — «Mis avisos»

Depende de la Tarea 1 (textos) y de la aprobación del artefacto de diseño.

**Files:**
- Create: `routes/notices-portal.php` (requerido desde `routes/web.php` junto a `notifications-portal.php`), `app/Modules/WorkerAccess/Http/Controllers/NoticePreferencesController.php`, `app/Modules/WorkerAccess/Http/Requests/UpdateNoticePreferencesRequest.php`, `resources/js/pages/worker-access/notices.tsx`, `resources/js/components/worker-access/notice-topic-switch.tsx`, `tests/Browser/WorkerNoticesTest.php`
- Modify: `resources/js/components/worker-access/home-account.tsx` (entrada «Mis avisos»), `tests/Unit/PortalFrameTest.php` (la página nueva), `tests/Unit/BrowserCoverageTest.php` si lista páginas
- Test: `tests/Feature/WorkerAccess/NoticePreferencesTest.php`

**Interfaces:**
- Rutas con `ResolveWorkerTenant`, `RequireWorkerSession`, `worker.proof`: `GET me/{tenant}/notices` → `portal.notices.show`, `PUT` → `portal.notices.update` (throttle `portal-views` / `portal-actions`).
- Props: `hasMobile: bool`, `topics: list<{topic, label, muted, canMute}>` (solo temas del portal: sin Recruitment ni SurveyInvitations). `canMute` = `personMayMute()` y empresa `personCanMute`.
- Request: `muted` array de valores de `NoticeTopic`; llama a `SaveNoticeMutes`.
- Parte de `push-offer.tsx` y las piezas de `home-account` (no hay página de push: `portal.push.show` es JSON).

- [ ] **Step 1: Artefacto de diseño** como en la Tarea 28 (claro, oscuro, 375 px; con y sin celular; obligatorios con «Tu empresa te los manda siempre»). Enlace a Victor.
- [ ] **Step 2:** Tests: sin sesión 401/redirect; guarda y vuelve; sin celular no hay interruptores; otra empresa 404; props sin datos de otras personas.
- [ ] **Step 3:** `php artisan test --compact tests/Feature/WorkerAccess/NoticePreferencesTest.php` → FAIL (la ruta `portal.notices.show` no existe).
- [ ] **Step 4:** Implementar.
- [ ] **Step 5:** `php artisan test --compact tests/Feature/WorkerAccess/NoticePreferencesTest.php` → PASS; `RouteSecurityTest`, `FormRequestAuthorizationTest`, `PortalFrameTest`, `npm run types:check`, `npm run check`; Pint; PHPStan.
- [ ] **Step 6: Navegador.** `visitPage()` de `worker-access/notices` (axe, sin errores de JS ni CSP) → PASS; a mano en claro, oscuro y 375 px.
- [ ] **Step 7:** `git commit -m "La persona apaga en Mis avisos los temas que no quiere por WhatsApp"`

### Task 30: Humi — lector de WhatsApp y avisos

**Files:**
- Create: `app/Modules/Assistant/Support/Readers/WhatsAppReader.php`
- Modify: `AssistantServiceProvider.php` (registro), `tests/Feature/Assistant/ModuleCoverageTest.php` solo si una exención cambia de razón (Messaging y WorkerAccess siguen exentos; el lector lee `NoticeMutes::counts()` por contrato, lo que la exención permite)
- Test: `tests/Feature/Assistant/WhatsAppReaderTest.php`

**Interfaces:**
- `ComplianceReader` con `ComplianceStatus('whatsapp', 'WhatsApp', 'not_applicable', 'Informativo', …)`: encendido o apagado; versión vigente o «en pausa: acepta el texto nuevo»; temas apagados por la empresa; cuántas personas apagaron cada tema. Lee `CompanyChannels`, `CompanyNoticeTopics` y `NoticeMutes`. Nunca nombres, celulares ni quién.

- [ ] **Step 1:** Tests: los tres estados; los conteos; sin nombres ni números en el texto.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Assistant/WhatsAppReaderTest.php tests/Feature/Assistant/ModuleCoverageTest.php` → FAIL (`WhatsAppReader` no existe).
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Assistant/WhatsAppReaderTest.php tests/Feature/Assistant/ModuleCoverageTest.php` → PASS (`ModuleCoverageTest` también); Pint; PHPStan.
- [ ] **Step 5:** `git commit -m "Humi sabe si WhatsApp está en pausa y qué temas avisan"`

### Task 31: Documentos que son código y demo

**Files:**
- Modify: `docs/operations/whatsapp.md` (`WHATSAPP_TEMPLATES_ENABLED`, qué habilitar y cuándo, 80 %, 131049, `tenancy:ask-whatsapp-consent`), `docs/operations/demo.md` (una sesión preparada antes del deploy se vuelve a preparar), `app/Modules/Messaging/README.md`, `app/Modules/WorkerAccess/README.md` (correo siempre + WhatsApp aparte; sin `PortalNoticeUndelivered`), `app/Modules/Onboarding/README.md` (límite del Roster), `app/Modules/Recruitment/README.md`; `scripts/ci-code-changed.sh` solo si un documento nuevo lo lee un test
- Test: `tests/Unit/OperationsDocsTest.php`, `tests/Unit/CiCodeChangedTest.php`, `DemoChannelRulesTest`

- [ ] **Step 1:** `php artisan test --compact --filter='OperationsDocsTest|CiCodeChangedTest|DemoChannelRulesTest|EnvExampleTest'` → PASS tras editar.
- [ ] **Step 2:** `git commit -m "Documentos: avisos por WhatsApp, lista de plantillas y la demo tras el texto nuevo"`

### Task 32: Enviar plantillas a Meta

Solo con los textos de la Tarea 1 aprobados y con permiso explícito de Victor en el chat para crear las plantillas.

- [ ] **Step 1:** `php artisan messaging:export-templates --path=<scratchpad>` y tomar las 7 `_v2` y cualquier plantilla registrada que `whatsapp_biz_list_templates` no muestre.
- [ ] **Step 2:** `whatsapp_biz_create_template` por cada una (business `378046832777399`, WABA `2209506663278421`, categoría UTILITY, `es_MX`), con el JSON exportado. Anotar el estado devuelto.
- [ ] **Step 3:** Reportar al orquestador la lista y su estado; Victor agrega cada una a `WHATSAPP_TEMPLATES_ENABLED` en Dokploy cuando Meta la apruebe (no se toca `.env` de producción).

### Task 33: Cierre

- [ ] **Step 1:** `git fetch origin && git merge origin/main`; resolver conflictos; tests acotados de lo que tocó el merge.
- [ ] **Step 2:** Pedir turno al orquestador. Con turno: `composer test` (suite completa), `npm run build && composer test:browser`, y mutación acotada a las clases nuevas con `mutates()`: `APP_URL=http://localhost composer mutate -- --class=App\\Modules\\WorkerAccess\\Support\\PortalNoticeSender` (y `ChannelRules`, `LedgerWhatsAppQuota`, `CounterHold`, `SaveNoticeTopics`, `SaveNoticeMutes`, `CandidateWhatsApp`, `RemindNewcomers`, `RemindInterviews`, `RemindExpiringOffers`). Esperado: todo verde y mutación ≥ 95 %; un mutante vivo pide un test, nunca bajar `--min`.
- [ ] **Step 3:** Commit de lo que el cierre haya ajustado.
- [ ] **Step 4:** Escribir el texto del PR con `.github/pull_request_template.md` (RED/GREEN, checklist, textos aprobados, lo que Victor configura: `WHATSAPP_TEMPLATES_ENABLED`, tarifa MARKETING) en `<scratchpad>/pr-avisos-whatsapp.md`.
- [ ] **Step 5:** Mensaje al orquestador: «lista: claude/avisos-whatsapp @ <sha>». Sin push.

---

## Contradicciones del diseño con el código, resueltas aquí

1. **Dónde vive `NoticeTopic`:** `Tenancy\Data` (los demás módulos ya dependen de Tenancy, que guarda los temas).
2. **Repartos antes de despachar** (Disclosure, Seating, Telework): el diseño dice «misma regla con `ChannelPicker`», pero son avisos, que ya no eligen canal: usan `PortalNotices::reachesByWhatsApp()`. Con `MailQuota` agotado, el WhatsApp sí sale y el correo no (`mail: false`).
3. **Botón del candidato:** Meta fijó `/m/{{1}}`, que sirve WorkerAccess; `NoticeLinkController` cae a `Recruitment\Contracts\CandidateStatusCodes`. El código es por empresa (como `PortalCode`), no por candidato: no revela a nadie.
4. **`{{forma}}`:** el diseño dice «descuento en nómina»; el enum y lo enviado a Meta, «descuento por nómina». Se usa «descuento por nómina».
5. **Nuevo ingreso sin celular en `Newcomers`:** quien el `Roster` deja fuera (padrón incompleto) recibe solo correo; no se amplía `Newcomers`.
6. **«Después de la invitación al portal»:** no hay evento de invitación; el aviso de documentos se retrasa 5 minutos.
7. **`BusinessDays`** era interno de Gastos: pasa a `App\Support`.
8. **Pendientes** solo cuenta fuentes con módulo: se agrega `PendingWork::COMPANY`.
9. **80 %:** `CounterHold` escribe el límite en `quota`; el techo va aparte para no falsear la cuota que muestra Canales.
10. **Lista vacía por omisión:** solo gobierna avisos y plantillas nuevas o cambiadas; las invitaciones de hoy no la leen. `worker_invite_v2` conserva su interruptor. Clima usa v2 solo si está habilitada.
11. **Costo por tema:** el diseño no da fórmula: aceptados del tema en 30 días × precio UTILITY.
12. **Ejemplos de Meta:** se leen con el MCP antes de registrarlos; si difieren entre plantillas, cada una lleva los suyos.
13. **Agregado al diseño:** cancelar entrevista también manda a los entrevistadores el ICS de cancelación (solo correo): su calendario tenía la invitación.
14. **MARKETING:** solo las siete del diseño cambian de categoría en el código; `engagement_invite_v1`, `seating_invite_v1` y `worker_invite_v1` (que el levantamiento dice que Meta también tomó así) quedan `UTILITY`, como fijan `MessagingConsoleTest` y `TemplateRegistryTest`. Si Victor quiere cobrarlas como MARKETING, es un cambio aparte.
15. **Tareas nocturnas:** `expenses:route-requests` corre a las 00:50 y despacha recordatorios y el plan B: esos avisos esperan a las 8:00 con `PortalNotice::morning`.
16. **Tareas 11 y 12 del borrador se fundieron:** cambiar el contrato a `void` sin ajustar sus 17 usos dejaría un commit en rojo.

## Autorrevisión

- **Cobertura del diseño:** estado actual 1–12 → tareas 2, 4, 6a, 11–13, 15–27; decisiones 1 (11–12), 2 (16–19, 23–24), 3 (2–4, 6a, 6b, 13, 32), 4 (7, 9, 28), 5 (20–21), 6 (fuera de alcance); temas (5, 7, 8); avisos nuevos (16, 17, 18, 19, 23, 24); Gastos (15–16); avisos de tareas nocturnas con `PortalNotice::morning` (15; Ingreso y Reclutamiento corren de día); Reclutamiento (20–24); Encuestas (17); consentimiento (26–27); MARKETING y cobro (2–3, 6b, 13, 25, 32); cupo (9, 11); pantallas (28–29); datos (7–8, 20–21); Humi (30); documentos (15–16, 18–20, 23–24, 31); pruebas que exige el repo (en cada tarea). Sin huecos.
- **Tipos:** `PortalNotices::send(): void` y `reachesByWhatsApp(string, ?string, string): bool` (11, 13); `TemplateCatalog::enabled/notice` (4, 5, 11, 14, 22, 26); `NoticeTopic` (5 en adelante); `tryReserve(int, int = 100)` y `NOTICE_PERCENT` (9, 11, 22); `ChannelPicker::route(..., ?NoticeTopic)` (10, 11, 22); `NoticeMutes::counts()` (8, 29, 31).
- **Review Focus:** 1, 2 y 4 → Tarea 11; 3 → Tarea 9; 5 → Tarea 21.

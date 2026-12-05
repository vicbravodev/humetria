# Reglas de asistencia (retardo, autorización de extra, tope interno) — Plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** La política dice desde qué minuto hay retardo; la empresa o un centro pueden exigir autorización de horas extra,
fijar un tope interno semanal que solo avisa y tener su propia tolerancia.

**Architecture:** Las tres reglas viven en `attendance_policies` y, opcionales, en `attendance_center_modes`;
`CenterPolicy` resuelve la vigente por el centro **base** de la persona. Las horas extra se siguen calculando en vivo
(`HoursCalculator`); una tabla de días con extra, sincronizada en cola, alimenta la cola y los conteos, y las decisiones
son de solo inserción.

**Tech Stack:** Laravel (módulo `app/Modules/Attendance`), Inertia + React, Pest, Vitest, Postgres.

**Spec:** `docs/superpowers/specs/2026-12-04-reglas-horas-extra-design.md` · Lienzo:
https://claude.ai/artifact/756P7zGXKQQ9DvEKEMQdFF

## Global Constraints

- Reglas de `CLAUDE.md`: TDD, PHPStan `max` sin supresiones, TS sin `as`/`!`, código en inglés, UI en es-MX, sin dependencias nuevas.
- Antes del primer test: `composer worktree:setup`. Mientras se trabaja solo tests acotados; la suite completa es del CI.
- Ninguna hora trabajada desaparece ni se resta del registro, de «Mi semana» ni del reporte.
- Los topes y avisos legales no cambian ni se apagan.
- Defaults: autorización apagada, tope vacío, tolerancia 10 (0–120). Tope: horas enteras de 1 al tope legal del año en curso; en el centro `0` = sin tope, `null` = hereda.
- Manda el centro base de la persona, leído con su valor de hoy. Autorización, tolerancia y tope del centro aplican también en campo; zona y QR no.
- El motivo nunca va a logs, avisos ni reporte; `viewer` no lo lee.
- Nadie push ni PR sin que Victor lo pida. Commits sin atribución.
- Un commit por comportamiento (test + código), cada uno en verde: dentro de una tarea hay varios.
- Cada clase nueva que decide algo: su test la declara en `mutates()`. Toda acción que cambia estado escribe log.
- Cada modelo nuevo: `tenant_id`, `BelongsToCurrentTenant`, factory en `database/factories/Attendance/`, prueba de que otra empresa no lee ni decide (404).

**Tests existentes que cambian por decisión del dueño (decirlo en el PR):** el payload de `PolicyPageTest` y el helper
`saveRules` de `CenterRulesTest` (campos nuevos); defaults de `CompanyPolicyTest`; el encabezado del CSV
(`AuthorityReportExportTest`); toda aserción de que la tolerancia es pareja para todos los centros; la prueba de que un
centro en campo rechaza reglas (ahora solo zona y QR); el texto de «reglas propias» de Humi (`ComplianceOverviewModulesTest`); las listas de `TemplateRegistryTest` (`portalNotices()` y variables).

## Review Focus

1. Corregir el lunes mueve el extra del viernes por el máximo semanal: un viernes ya decidido vuelve a Pendiente (T6).
2. Los minutos cambian y regresan a lo decidido: la decisión vuelve a aplicar, porque guarda los minutos (T6).
3. Decidir en bloque con filas propias, cambiadas y válidas: las válidas se guardan y las otras se cuentan aparte (T8).
4. Una persona dada de baja con días pendientes sigue en la cola y se puede decidir (T9).
5. Permiso de centros apagado con valores propios: manda la empresa, lo propio se conserva y la cola deja de mostrar esos días (T3, T9).

---

### Task 1: Criterios v0.16 y política de la empresa

**Files:**
- Modify: `docs/normas/jornada/criterios.md` (2.3, 2.6, 2.10 nuevo, 4.1, 6.1 e Historial v0.16 según la sección 5 del spec; además 4.5: tolerancia, autorización y tope sí aplican en campo; 5.4: decidir horas extra entra en «nadie decide sobre su propio registro»; 8.1: Mi semana muestra estado y motivo del extra)
- Create: `database/migrations/2027_03_01_100000_add_overtime_rules_to_attendance.php`
- Modify: `Models/AttendancePolicy`, `Support/CompanyPolicy`, `Actions/SavePolicy`, `Http/Requests/PolicyRequest`, `Http/Controllers/PolicyController`, `lang/es/validation.php`
- Modify: `resources/js/components/attendance/{policy-form,policy-fields,policy-numbers}.tsx`, `resources/js/lib/attendance/policy-numbers.ts`; bloque nuevo `components/attendance/policy-overtime.tsx`
- Test: `tests/Feature/Attendance/PolicyPageTest.php`, `CompanyPolicyTest.php`, `tests/js/lib/attendance/policy-numbers.test.ts`

**Interfaces — Produces:**
- Columnas `attendance_policies.overtime_requires_authorization` (bool, default false) y `internal_overtime_cap_hours` (smallint null, check > 0).
- Columnas `attendance_center_modes.late_tolerance_minutes` (smallint null, check 0–120), `overtime_requires_authorization` (bool null), `internal_overtime_cap_hours` (smallint null, check ≥ 0).
- `SavePolicy::handle(..., bool $overtimeRequiresAuthorization = false, ?int $internalOvertimeCapHours = null)` (al final de la firma actual).
- `latenessFrom(tolerance: number): number` en `lib/attendance/policy-numbers.ts`.
- Props de la política: `overtimeRequiresAuthorization`, `internalOvertimeCapHours: number|null`, `legalOvertimeCapHours: number`.

- [ ] Editar criterios y correr `php artisan test --compact tests/Unit/Attendance` → PASS (hay tests que los leen). Commit.
- [ ] Tests que fallan: guardar `overtime_requires_authorization=true, internal_overtime_cap_hours=6` persiste ambos y la bitácora `attendance.policy_saved` los trae; sin guardar nada los defaults son `false`/`null`; tope `0`, `10` con el reloj fijo en 2026 (legal 9) y `1.5` → error en `internal_overtime_cap_hours`; `9` pasa; `viewer` → 403. Vitest: `latenessFrom(10) === 11`, `latenessFrom(0) === 1`.
- [ ] `php artisan test --compact tests/Feature/Attendance/PolicyPageTest.php` → FAIL; implementar; → PASS.
- [ ] UI según lienzo `Main.dc.html`: pista «Retardo a partir del minuto N+1. Solo se muestra: Humetria no descuenta tiempo ni marca faltas.» (sigue el borrador); bloque «Horas extra» con «Las horas extra requieren autorización» y «Tope interno de horas extra» (apagado envía `null`), en la misma barra de guardar. `npm run check && npm run types:check`.
- [ ] Commit.

### Task 2: Reglas del centro (backend)

**Files:**
- Modify: `Models/AttendanceCenterMode`, `Support/CenterPolicy`, `Actions/SaveCenterRules`, `Http/Requests/CenterRulesRequest`, `Http/Controllers/CenterRulesController` (el aviso deja de decir solo «de zona y de QR»)
- Test: `CenterPolicyTest.php`, `CenterRulesTest.php`

**Interfaces:**
- Consumes: columnas de T1.
- Modifica también: `AttendanceCenterMode::withOwnRules()` (cuenta las seis; en campo solo las tres nuevas) y el aviso de `CenterRulesController::allow` («reglas propias»).
- `CenterPolicy::applied()` se parte por tipo de regla: zona y QR solo en modo empresa (lo leen `MarkPolicyCheck`, `MarkController`, `KioskBadgeController`); las tres nuevas también en campo.
- En campo, guardar **conserva** los valores de zona y QR que la fila ya tenía: la pantalla manda `null` en ellos y no deben borrarse.
- Produces: `CenterPolicy::merge()` devuelve además `late_tolerance_minutes`, `overtime_requires_authorization`, `internal_overtime_cap_hours` (el `0` del centro sale como `null`). `ownCount()` cuenta las seis.
- Produces: `SaveCenterRules::handle(string $workCenterId, ?OutOfZoneRule $outOfZone, ?bool $qrOnsite, ?bool $qrBreaks, ?string $reason, ?int $lateTolerance = null, ?bool $requiresAuthorization = null, ?int $capHours = null)`.

- [ ] Tests que fallan:
  - centro con tolerancia 20, autorización `true`, tope 4 y permiso encendido → `CenterPolicy::for()` los devuelve; permiso apagado → los de la empresa y la fila conserva lo suyo;
  - en modo campo aplican las tres nuevas y no zona/QR; guardar las tres en campo pasa, mandar zona o QR en campo sigue dando `FIELD`; un centro con QR propio pasa a campo, guarda la tolerancia, vuelve a modo empresa y conserva su QR;
  - `withOwnRules()` incluye un centro con solo tolerancia propia, en empresa y en campo;
  - piden motivo: tolerancia 10→20, autorización exigida→no exigida, tope 6→8, 6→sin tope (`0`), y volver a «De la empresa» cuando eso afloja; no piden: 20→10, empezar a exigir, 8→6, sin tope→6;
  - validación: tolerancia 121 y tope por encima del legal → error.
- [ ] Correr ambos archivos → FAIL; implementar (`refuseLocked` en campo rechaza solo si llega zona o QR); → PASS. Commit.

### Task 3: Reglas del centro (pantalla)

**Files:**
- Modify: `resources/js/lib/attendance/center-rules.ts`, `components/attendance/{center-rules,center-rule-row,center-rules-reason-dialog,policy-center-rules}.tsx`, `pages/attendance/center.tsx`, `Support/AttendancePages::{center,centers}()` (props del centro), `types/attendance*.ts`
- Test: `tests/js/lib/attendance/center-rules.test.ts`, `CenterRulesTest.php` (props), `tests/Browser/AttendanceCenterTest.php`

**Interfaces — Consumes:** `CenterPolicy`, `SaveCenterRules` (T2). Lienzo `Centro.dc.html`.

- [ ] Tests que fallan: `loosens()` en TS con los mismos casos de T2; props del centro traen valor propio, heredado y `legalOvertimeCapHours`.
- [ ] Implementar filas «Tolerancia de retardo», «Autorización de horas extra», «Tope interno» (De la empresa / propia); en campo solo esas tres. Actualizar la descripción de lo que sigue siendo de la empresa (conservación, precisión, personal de confianza).
- [ ] Vitest, Feature, `npm run build`, `composer test:browser -- --filter=AttendanceCenter` → PASS. Commit.

### Task 4: Tolerancia del centro base en las lecturas

**Files:**
- Create: `Support/BaseRules.php`
- Modify: `Support/{PersonWeek,PersonPages,TodayAtWork}`, `Actions/BuildAuthorityReport`, `resources/js/lib/attendance/overview-today.ts`
- Test: `WeekTest`, `PersonPageTest`, `OverviewTest`, `AuthorityReportTest`

**Interfaces — Produces:** `BaseRules::of(array $centerByEmployee /* employeeId => workCenterId */): array<string, AttendancePolicy>` por empleado, sobre `CenterPolicy::forMany()` (consultas fijas). `TodayAtWork::of()` devuelve `tolerance: int|null` (`null` cuando los centros en vista difieren; la UI dice «según la tolerancia de cada centro»). Revisar también quien lo consume en PHP: `AttendancePages`, `Data/AttendanceSetup`, `CompanyAttendanceStanding`.

- [ ] Test que falla por lectura: base con tolerancia 20, llegada 15 min tarde → sin retardo en Mi semana, persona, «Hoy» y reporte; visita a otro centro con tolerancia 0 → sigue mandando la base; `expectsDatabaseQueryCount` de esas pantallas no crece con más personas.
- [ ] FAIL → implementar → PASS. Commit.

### Task 5: Tope interno semanal

**Files:**
- Modify: `Support/{TeamWeek,PersonWeek,PersonWeeks,PersonPages,AttendancePages}`, `Data/AttendanceSetup`, `Support/CompanyAttendanceStanding`, componentes del resumen y de la persona, `lib/attendance/{attention,person}.ts`
- Test: `OverviewTest`, `PersonPageTest`, Vitest de `attention`

**Interfaces:** Consumes `BaseRules` (T4). Produces: cada fila de semana del panel trae `overInternalCap: int|null` (las horas del tope rebasado); el resumen, `internalCapExceeded: int` (personas, semana en vista). `Data/AttendanceSetup` gana `overInternalCap: int` (semana en curso), calculado en `CompanyAttendanceStanding` sobre los `TeamWeek::summaries` que ya hace; Humi lee ese.

- [ ] Test que falla: tope 6 con 6:00 → `null`; 6:01 → `6`; tope del centro base manda; «sin tope» del centro → `null`; los avisos legales salen igual con y sin tope; «Mi semana» y el reporte no lo traen.
- [ ] FAIL → implementar; texto «Pasó tu tope de N h» con tono distinto del aviso legal → PASS. Commit.

### Task 6: Días con extra, decisiones y sincronía

**Files:**
- Create: migración `..._create_attendance_overtime_tables.php`; `Models/{OvertimeDay,OvertimeDecision}`; `Enums/{OvertimeStatus,OvertimeVerdict}`; `Support/{OvertimeWeeks,OvertimeStates,OvertimeRules}`; `Actions/SyncOvertimeDays`; factories
- Test: `tests/Feature/Attendance/OvertimeSyncTest.php`

**Interfaces — Produces:**
- `attendance_overtime_days`: uuid, tenant, employee, `date`, `minutes` (>0), `status` (`pending|authorized|not_authorized`), único (tenant, employee, date).
- `attendance_overtime_decisions` lleva además `seq bigserial` con índice (tenant, employee, date, seq), como `attendance_mark_reviews`: la última decisión se lee por `seq`, nunca por `created_at` ni por el UUID.
- `OvertimeWeeks::fromSummary(WeekSummary $summary, array $marksByDay, ?string $latestMarkId, string $timezone): array<string,int>` — función pura que quita los días abiertos o sin salida; la usan `of()`, `PersonWeek` y el reporte, así el filtro vive en un solo lugar y no se cargan las marcas dos veces.
- `attendance_overtime_decisions`: uuid, tenant, employee, date, `minutes`, `decision` (`authorized|not_authorized`), `reason`, `decided_by`, `created_at`; solo inserción con triggers como `attendance_mark_reviews` (UPDATE, DELETE, TRUNCATE).
- `OvertimeWeeks::of(list<string> $employeeIds, CarbonImmutable $from, CarbonImmutable $to): array<string, array<string,int>>` — minutos por empleado y fecha, semanas completas, en la zona del centro de cada quien; calcula la semana **completa** con `HoursCalculator` (los días abiertos cuentan para el máximo semanal) y quita los abiertos o sin salida solo de la **salida**; el descanso trabajado no cuenta. Es la única fuente de minutos: cola, decisión, persona, «Mi semana» y reporte dan lo mismo.
- `OvertimeStates::of(array $minutes): array<string, array<string, array{status: OvertimeStatus, reason: string|null, minutes: int}>>` — aplica la última decisión **solo si sus minutos son los actuales**.
- `OvertimeRules::anyRequires(): bool`; `OvertimeRules::requiring(list<string> $employeeIds): list<string>` (centro base, bajas incluidas).
- `SyncOvertimeDays::handle(list<string> $employeeIds, CarbonImmutable $from): void` — desde el lunes de `$from` hasta la semana en curso; inserta, actualiza y borra (sin extra). Una transacción por persona **y semana**, con `MarkLock::of`, igual que `DecideOvertime`: el candado también lo toma quien marca y no debe durar todo un historial.
- `OvertimeRules::days(): Builder<OvertimeDay>` — los días de quien su centro base exige hoy; lo comparten pestañas, Pendientes y Humi. Si ningún centro tiene regla propia en vigor, es la tabla tal cual, sin leer el padrón. ponytail: con reglas propias filtra por ids del padrón en memoria; si pesa, guardar el centro base en la fila.
- Los triggers copian el de `attendance_mark_reviews`, con la excepción de borrado de la empresa demo (`tenants.is_demo`) para que su reinicio siga funcionando.

- [ ] Tests que fallan: día de 9 h con horario de 8 → fila de 60 `pending`; correr dos veces no duplica; corregir a 8 h borra la fila; día sin salida y descanso trabajado no crean fila; **(RF1)** semana en el máximo ordinario: corregir el lunes cambia los minutos del viernes decidido → `pending`; **(RF2)** regresar a los minutos decididos → vuelve `authorized`; `UPDATE`/`DELETE` de una decisión lanza; otra empresa no ve filas; el reinicio de la demo borra días y decisiones; una semana con un día abierto y desborde semanal da los mismos minutos que `PersonWeek`; dos decisiones del mismo segundo: manda la de `seq` mayor; número fijo de consultas para 1 y para 30 personas.
- [ ] FAIL → implementar → PASS (incluye `tests/Feature/TenantScopedModelsTest.php`). Commit.

### Task 7: Cuándo se sincroniza

**Files:**
- Create: `Jobs/SyncOvertime`, `Actions/DispatchOvertimeSync`, `Listeners/{SyncOnCorrection,SyncOnOfflineMark,SyncOnMove}` (`EmployeeMoved`: cambia la zona en que se corta su semana; esa persona desde su primera marca)
- Modify: `Actions/{SavePolicy,SaveCenterRules,AllowCenterRules,SaveSchedule}`, `Providers/AttendanceServiceProvider`, `routes/console.php`
- Test: `OvertimeSyncTriggersTest.php`

**Interfaces — Produces:** `SyncOvertime(string $tenantId, ?array $employeeIds = null, ?string $from = null)` (`ShouldQueueAfterCommit`, `tries=3`, `backoff=[60,300]`, `timeout=50`, por debajo del `retry_after` de 90 s; `null` = **toda la empresa que ha marcado, bajas incluidas** (el centro base se filtra al leer) / desde su primera marca; cada job hace a lo más 50 personas × 12 semanas y despacha el siguiente). Comando `attendance:dispatch-overtime-sync`, diario, `onOneServer()->withoutOverlapping()`.

- [ ] Tests que fallan (`Queue::fake()` para el despacho, uno de punta a punta sin fake): historial completo al encender en la empresa, al pasar un centro a «Se exige» y al encender «Los centros pueden cambiarla» con algún centro que la exige; apagar no despacha; el nocturno despacha solo empresas con `anyRequires()` y con el módulo Asistencia, desde hace 5 semanas; cambiar de centro base sincroniza a esa persona desde su primera marca; un historial de más de 12 semanas se reparte en varios jobs; corregir, anular o aceptar una marca sin conexión sincroniza a esa persona desde 7 días antes de la hora más antigua tocada; un horario guardado con fecha pasada sincroniza desde esa fecha; sin autorización exigida ningún disparador despacha.
- [ ] FAIL → implementar → PASS. Commit.

### Task 8: Decidir

**Files:**
- Create: `Actions/DecideOvertime`, `Data/OvertimeOutcome`, `Events/OvertimeNotAuthorized`, `Http/Requests/DecideOvertimeRequest`, `Http/Controllers/OvertimeController` (`decide`)
- Modify: `routes/attendance.php`, `lang/es/validation.php`, `lib/attendance/audit-labels.ts`
- Test: `DecideOvertimeTest.php`

**Interfaces — Produces:**
- `POST admin/{tenant}/attendance/overtime/decisions` (`tenant.attendance.overtime.decide`, `manage-attendance`): `days: [{employee_id, date, minutes}]` (1–50, sin pares persona-fecha repetidos), `decision`, `reason` (3–500).
- `DecideOvertime::handle(array $days, OvertimeVerdict $verdict, string $reason, int $userId): OvertimeOutcome(int $decided, int $own, int $changed)` — una transacción por día: `MarkLock::of`, `OwnRecord::check($userId, $employeeId, 'decide_overtime')`, recalcular en vivo, insertar decisión, actualizar la fila (la crea si faltaba).
- `OvertimeNotAuthorized(string $employeeId, string $decisionId)`: uno por persona y petición, solo por días que **pasan** a no autorizado.

- [ ] Tests que fallan: autorizar guarda decisión, estado, bitácora `attendance.overtime_decided` (empleado, fecha, decisión, minutos) y el motivo no aparece en el log; minutos enviados ≠ vivos → nada se decide, la fila queda al día y un solo día responde «El día cambió, revísalo otra vez»; propio → `OwnRecordRefused::MESSAGE`, salvo dueño único (queda `attendance.self_approved`); **(RF3)** bloque con propio + cambiado + válido → `OvertimeOutcome(1,1,1)` y el aviso lo dice; centro base que no la exige → cuenta como cambiado; empleado de otra empresa → 404; `viewer` → 403; dos días no autorizados de una persona → un evento; repetir «No autorizado» → ninguno; sin motivo → error; el mismo persona-fecha dos veces → error; confirmar semana queda igual (no se reabre).
- [ ] FAIL → implementar → PASS (incluye `FormRequestAuthorizationTest`, `RouteSecurityTest`). Commit.

### Task 9: Página «Horas extra», menú y Pendientes

**Files:**
- Create: `Support/OvertimePages`, `Contracts/OvertimeAuthorization` (`required(): bool`, atado a `OvertimeRules`), `resources/js/pages/attendance/overtime.tsx`, componentes `components/attendance/overtime-*.tsx` (lienzo `HorasExtra.dc.html` y `Motivo.dc.html`; reusar `count-tabs`, `bulk-bar`, `search-field`, `form-dialog`)
- Modify: `OvertimeController` (`index`), `routes/attendance.php`, `Tenancy/Support/RoutePermissions` (`tenant.attendance.overtime.index => view-attendance`, antes del comodín), `Tenancy/Http/Middleware/{ResolveTenant,AnswerPendingCount}` (prop diferida `attendance_overtime` en el grupo de `pending`, para no sumar consultas a cada página; `AnswerPendingCount` hoy compara el encabezado parcial exactamente con `pending`, así que debe aceptar las dos claves del grupo; sin Asistencia o sin `view-attendance` es `false` sin consultar), `lib/attendance-navigation.ts`, `types/`, `Support/AttendancePendingWork`
- Test: `OvertimePageTest.php`, `AttendancePendingWorkTest`, `tests/Feature/PaginatedListsTest.php`, `tests/Browser/AttendanceOvertimeTest.php`

**Interfaces — Produces:** `GET admin/{tenant}/attendance/overtime?tab=pending|decided&search=` → `attendance/overtime` con `days` (paginado: `employeeId, name, center, date, minutes, status, reason, decidedBy, overInternalCap: int|null`; esta última = horas del tope del centro base cuando la suma de la tabla en la semana de ese día lo pasa, en una consulta por página, y la fila dice «Pasó tu tope de N h» como en el lienzo), `counts{pending,decided}`, `required`, `canDecide`. Filas de `OvertimeRules::days()`; la búsqueda por `Roster::matchingIds(new RosterQuery(employeeIds: …, search: …))`.

- [ ] Tests que fallan: pestañas y conteos; pendientes del más antiguo al más nuevo; búsqueda y paginación en el servidor; `viewer` entra, `reason` null y sin acciones; centro base que no la exige no sale; **(RF4)** persona de baja con día pendiente sale y se decide; **(RF5)** apagar el permiso de centros esconde los días del centro y conserva las filas; el pedido diferido del menú responde las dos props sin volver a abrir la página (un test que cuente la bitácora); sin nadie que la exija: estado vacío con liga a la política y sin entrada de menú; Pendientes de la empresa muestra **una sola fila** «N días de horas extra por autorizar» (singular con 1), con la fecha del más antiguo, que abre la cola; suma 1 al contador y no desplaza correcciones ni marcas; fila con extra semanal sobre el tope dice «Pasó tu tope de N h», 6:00 con tope 6 no; consultas fijas.
- [ ] FAIL → implementar → PASS; prueba de humo con `visitPage()` (claro, oscuro, móvil, axe). Commit.

### Task 10: Página de la persona y «Mi semana»

**Files:**
- Modify: `Support/{PersonWeek,PersonPages}`, componentes de la semana en panel y portal (lienzo `MiSemana.dc.html`), `types/`
- Test: `PersonPageTest`, `WeekTest`, `tests/Browser/AttendanceWeekTest.php`

**Interfaces:** Consumes `OvertimeStates`, `OvertimeRules`, ruta de T8. Produces: cada día trae `overtimeApproval: {status, reason}|null` (`null` sin extra, día abierto o centro base sin exigirla).

- [ ] Tests que fallan: estado y motivo en Mi semana; `viewer` ve estado sin motivo; quien administra decide desde la página de la persona (mismo diálogo); el `digest` de la semana no cambia al decidir; la tableta del centro no recibe la prop.
- [ ] FAIL → implementar → PASS. Commit.

### Task 11: Aviso «No autorizado»

**Files:**
- Create: `Listeners/TellOvertimeAnswer`, `Jobs/SendOvertimeAnswer`, `Notifications/OvertimeAnswered`, `Notifications/Listeners/NotifyOvertimeNotAuthorized`
- Modify: `Messaging/Support/TemplateRegistry` (`attendance_overtime_v1`, tema `Attendance`: «{{empresa}} revisó horas extra de su registro de asistencia. Puede ver la respuesta en su portal.», botón «Ver mi semana»), `Notifications/Enums/PushKind` (`OvertimeReviewed = 'overtime_reviewed'`), `resources/js/lib/pwa/sw-rules.ts` (texto «Recursos Humanos revisó sus horas extra», pantalla `/week`), READMEs de Notifications, texto del aviso de privacidad de avisos, ambos providers, `resources/js/lib/operations-messaging.ts` (`attendance_overtime`, o falla `TemplateLabelsTest`). La plantilla **no** se agrega a la lista de habilitadas de `config/whatsapp.php` hasta que Meta la apruebe
- Test: `OvertimeNoticeTest.php`, `WhatsAppNoticesTest`, tests de plantillas de Messaging, `tests/js/lib/pwa/sw-rules.test.ts`, tests de Notifications

**Interfaces:** Consumes `OvertimeNotAuthorized` (T8). Mismo patrón que `SendCorrectionAnswer`, pero un solo aviso por persona aunque RH decida en varias tandas: el job se retrasa 5 minutos y es `ShouldBeUnique` por empresa y persona; el push sale del mismo job vía un evento `OvertimeAnswerSent(string $employeeId)`. Asunto: «{empresa} revisó sus horas extra».

- [ ] Tests que fallan: correo (usted, sin motivo, fecha ni decisión), `PortalNotice` con la plantilla, push solo con `{"kind":"overtime_reviewed"}`; autorizar no avisa; dos peticiones seguidas sobre la misma persona → un correo y un push; si al correr el job ya no queda ningún día no autorizado, no manda; baja o sin canal no recibe; módulo apagado no manda.
- [ ] FAIL → implementar → PASS. Commit.

> La plantilla nueva hay que darla de alta en Meta (paso manual de Victor). Hasta entonces el aviso sale por correo y push.

### Task 12: Reporte para la autoridad

**Files:** Modify `Data/AuthorityRow` (`?string $overtimeApproval = null`), `Actions/BuildAuthorityReport`, `Support/{AuthorityCsv,ReportPages,PrintableReport}`, componentes y tipos del reporte. Test: `AuthorityReport{,Export,Page,Print}Test`.

**Interfaces — Consumes:** `OvertimeWeeks`, `OvertimeStates`, `OvertimeRules::requiring()` (T6), por tanda del reporte.

- [ ] Tests que fallan: última columna del CSV «Autorización de extra» con «Extra autorizado» / «Extra no autorizado» / «Extra por autorizar»; en pantalla e impreso como nota; no cuenta «con avisos», ni filtros ni totales; sin exigirse, columna vacía y todo lo demás idéntico; horas ordinarias, dobles y triples iguales; sin motivo; consultas por tanda fijas.
- [ ] FAIL → implementar → PASS. Commit.

### Task 13: Humi y cierre

**Files:** Modify `Assistant/Support/Readers/AttendanceReader`, `Support/PanelLinks` (`attendanceOvertime()`), el contrato público de Asistencia que el lector use (`AttendanceStanding`). Test: tests del lector y `ModuleCoverageTest`.

**Interfaces — Consumes:** `OvertimeRules::{anyRequires,days}()` (T6) y el conteo `internalCapExceeded` (T5).

- [ ] Tests que fallan: días por autorizar → Asistencia «Pendiente» con liga a «Horas extra»; personas sobre su tope esta semana → solo informativo; ningún nombre ni motivo.
- [ ] FAIL → implementar → PASS. Commit.
- [ ] `composer test:fast`, Pint, PHPStan, `npm run check`, `npm run types:check`, `npm run build` y humo de navegador de las páginas tocadas → PASS.
- [ ] Revisión visual en la app (política, centro, Horas extra, persona, Mi semana) en claro y oscuro a 375/768/1024/1350/2000 px; mandar capturas a Victor. Sin push ni PR.

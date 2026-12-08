# PWA: el siguiente paso — plan de construcción

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** La persona ve un solo siguiente paso, navega con una verificación y solo vuelve a verificar para actuar.

**Architecture:** Una firma verificada abre la sesión de portal que ya existe (contrato nuevo de `WorkerAccess`); con ella, la pantalla Marcar es el Inicio y Mi semana se lee sin firmar. El siguiente paso es una función pura del frontend; «regreso» es una regla del servidor calculada sobre las marcas.

**Tech Stack:** Laravel 13, Pest, Inertia + React, TypeScript estricto, Vitest, WebAuthn (ya instalado). Sin dependencias nuevas.

**Spec:** `docs/superpowers/specs/2026-12-07-pwa-siguiente-paso-design.md` · **Lienzo:** https://claude.ai/artifact/6HktoiipwKGVq4J6YeyoZt

## Global Constraints

- Rama `claude/pwa-siguiente-paso`, worktree `.claude/worktrees/pwa-siguiente-paso`. Antes de la tarea 1: `composer worktree:setup`.
- CLAUDE.md completo: TDD, módulos solo por `Contracts/Events/Data`, clases `final`, sin supresiones, frontend 300/100 líneas, textos es-MX tratando de «usted», identificadores en inglés.
- Tests acotados (`php artisan test --compact --filter=…`, `npx vitest run <ruta>`), Pint y PHPStan. Nunca la suite completa tras cada cambio.
- Valores exactos: margen **60** min; recuerdo del nombre **30** días; ventana de regreso **8** h y **±4** h; salida olvidada **16** h (config actual); motivo **1–500** caracteres.
- Textos: «Regresé a trabajar», «Marcar mi regreso», «No, volver», «No soy {nombre}», «su huella, su rostro o su PIN». Ningún botón nombra «Face ID» ni «huella» ni lleva su ícono.
- Cada comportamiento nuevo con su test en la clase que declara `mutates()`; los límites exactos se prueban a ambos lados.
- Commits atómicos, a nombre del dueño, sin atribución. Sin push ni PR hasta que lo pida.

## Review Focus

1. Pantalla abierta desde ayer o marcada en otro lado: al tocar, el rechazo refresca el paso; nunca deja sin botón (tarea 6).
2. El servidor dice «regreso» y la pantalla no: `return_reason_required` abre el formulario y conserva el QR leído (tarea 7).
3. Marcar dos veces seguidas tras abrir la sesión: cambian el id y el token CSRF; la segunda firma y petición pasan (tarea 3).
4. La sesión caduca mientras recorre semanas: vuelve la pantalla «Vea su semana», no un 404 ni una semana vacía (tarea 4).
5. Sin internet con un dato de ayer o sin dato: Entrada/Salida, nunca «Regresar de comer» de otro día (tarea 8).

## Pruebas que cambian por decisión del dueño (2026-12-07)

Regla 2 de CLAUDE.md: fuera de esta tabla, ningún test existente se toca.

| Test | Antes | Después |
|---|---|---|
| `WorkerAccess/HomeTest`, `Browser/WorkerEntryTest`, `tests/js/lib/worker-access/portal.test.ts` | pestaña «Marcar»; Pendientes/Cuenta en memoria; Inicio propio | sin pestaña; rutas propias; Inicio redirige a Marcar |
| `Attendance/PunchWorkerSectionTest` | enlace fijo «Marcar» | solo la semana por confirmar, como pendiente |
| `Attendance/WeekTest`, `Browser/AttendanceWeekTest` | cada lectura firma | con sesión de llave no firma |
| `Attendance/PunchTest` (olvidar, marca) | olvidar no toca la sesión; marcar no la abre | olvidar la cierra; marcar la abre |
| `Attendance/AgreementTest` | texto vigente actual | con la frase del regreso |
| `Attendance/PunchTest` (segunda entrada) | entrada tras salida sin más | pide motivo si es regreso |
| `Attendance/PunchTest`, `Browser/{AttendancePunchTest,QrScannerTest}` (teléfono desconocido) | cuatro botones de marcar | «Identificarme»; los botones solo sin conexión |
| `RouteSecurityTest` | texto de `week.show`, `week.read`, `punch.*`, `worker.home` | describe la sesión; suma `worker.pending`, `worker.account` |

---

### Task 1: La norma y el acuerdo

**Files:** Modify `docs/normas/jornada/criterios.md` (versión 0.17, 5.1, 5.2, Historial), `app/Modules/Attendance/Support/CurrentAgreement.php` · Test `tests/Feature/Attendance/AgreementTest.php`

- [ ] Test: el cuerpo vigente contiene «Si después de marcar su salida regresa a trabajar el mismo día, se guarda el motivo que usted escriba; lo ve Recursos Humanos.» y quien aceptó la versión anterior queda sin aceptar. Verlo fallar.
- [ ] Escribir en 5.2 la regla y la tabla de la sección 5 de la spec, con «decisión del dueño, 2026-12-04/07»; agregar la frase al párrafo «Qué se guarda» de `CurrentAgreement::text()`.
- [ ] Verde y commit.

### Task 2: Regla de regreso en el servidor

**Files:** Create `app/Modules/Attendance/Support/ReturnToWork.php`, migración `add_return_reason_to_attendance_marks` · Modify `Models/AttendanceMark`, `Data` del contexto de marca (`MarkContext`), `Actions/RecordMark`, `Actions/RecordOfflineMark`, `Http/Requests/MarkRequest`, `Http/Controllers/MarkController`, `app/Logging/RedactSensitiveData.php`, `lang/es/validation.php`
**Test:** `tests/Feature/Attendance/ReturnToWorkTest.php` (nuevo, `mutates(ReturnToWork::class)`), `PunchTest`, `RecordOfflineMarkTest`

**Interfaces — Produces:**
- `ReturnToWork::is(CarbonImmutable $start, CarbonImmutable $closedStart, CarbonImmutable $closedEnd, ?AttendanceSchedule $schedule, string $timezone): bool`
- `ReturnToWork::applies(string $employeeId, CarbonImmutable $at, string $timezone): bool` (lee las marcas vigentes; falso sin jornada cerrada)
- Columna `attendance_marks.return_reason` (`text` nulo; `check` 1–500 y solo con `type = 'start'`)
- `MarkContext::$returnReason` (`?string`); entrada HTTP `return_reason`; rechazo `return_reason_required`
- El motivo se exige **solo en `MarkController::store`** (teléfono con conexión). `RecordMark` solo guarda lo que recibe: la tableta y la entrega sin conexión no cambian de comportamiento

- [ ] Test con dataset: las seis filas de la tabla de la spec, más 7:59 h / 8:00 h, ±4 h exactas y salida olvidada. Ver fallar.
- [ ] Implementar `ReturnToWork` y la migración (el trigger de solo inserción no se toca).
- [ ] Tests de `PunchTest`: regreso sin motivo → 422 `return_reason_required` y nada guardado; con motivo se guarda; entrada normal descarta el motivo; 501 caracteres → 422 de validación; la tableta (`KioskBadgeTest`) y la entrega sin conexión nunca rechazan.
- [ ] `return_reason` en `RedactSensitiveData` con su test, y en `validation.attributes` como «motivo del regreso».
- [ ] Verde, Pint, PHPStan, commit.

### Task 3: La firma abre la sesión y el teléfono recuerda el nombre

**Files:** Create `app/Modules/WorkerAccess/Contracts/WorkerSignIn.php`, `app/Modules/WorkerAccess/Support/KnownPerson.php` (vive en `WorkerAccess`: «Salir» también lo borra) · Modify `WorkerAccess/Support/WorkerSessionStore.php` (implementa el contrato) y su provider, `Attendance/Http/Controllers/{MarkController,WeekController}.php`
**Test:** `tests/Feature/WorkerAccess/SessionTest.php`, `PunchTest`, `KioskBadgeTest`, `OfflinePunchTest`, `Browser/AttendancePunchTest`

**Interfaces — Produces:**
- `WorkerSignIn::open(SignedBy $signed): void` — si ya hay sesión **de llave** de esa persona, solo `prove()` (no regenera); en cualquier otro caso (sin sesión, otra persona o sesión de enlace) `start(…, EntryVia::Key, …)`
- `WorkerSignIn::close(): void` — cierra la sesión y borra el nombre recordado (lo usan «No soy» y «Salir»)
- `WorkerSignIn::remembered(): ?string` — el `employeeId` de la cookie; la encola toda sesión que `start()` abre con `EntryVia::Key` (marcar, leer la semana o entrar; nunca un enlace)
- `WorkerSignIn::withKey(): ?WorkerIdentity` — la persona solo si su sesión se abrió con llave
- `KnownPerson` (interno): cookie cifrada, path `/me/{slug}`, 30 días, con `employeeId`, `credentialId` y cuándo se emitió; `remembered()` solo responde si **esa** llave sigue activa y se emitió después de `valid_after`

- [ ] Tests: marcar abre sesión; con sesión de enlace, marcar la convierte en sesión de llave (`withKey()` responde); una firma inválida no; leer la semana abre sesión; otra persona en el mismo navegador la reemplaza; la tableta y la entrega sin conexión no dejan sesión ni cookie; entrar con llave deja la cookie y entrar con enlace no; con solo la cookie, `punch.show` trae `person` sin marcas ni minutos (tarea 6); la cookie de otra empresa o de alguien de baja no saluda; tampoco la de una llave revocada aunque la persona tenga otra, ni una anterior a `valid_after`; `forget` borra cookie y cierra sesión; «Salir» (`worker.leave`, en `EntryController`) también borra la cookie.
- [ ] Implementar. `MarkController::forget` llama a `WorkerSignIn::close()`. Logs `worker_access.entered` (`via: key`, al abrir por una firma de marca o de semana) y `worker_access.left` (al decir «No soy»), con su prueba.
- [ ] Actualizar `app/Modules/WorkerAccess/README.md` (quién abre sesión) y `docs/operations/pwa.md` (la cookie de 30 días).
- [ ] Browser: marcar dos veces seguidas sin recargar (id y CSRF cambian). «No soy Ana» conserva la baja de avisos de hoy (`forgetPushHere`); sin sesión el borrado en el servidor responde 401 y aun así el teléfono se desuscribe (test en `tests/js` de `lib/notifications/push`).
- [ ] Actualizar `RouteSecurityTest`. Verde y commit.

### Task 4: Mi semana con una sola verificación

**Files:** Modify `Attendance/Http/Controllers/WeekController.php`, `resources/js/pages/attendance/week.tsx`, `hooks/use-week.ts`, `components/attendance/{week-screen,week-gate,week-nav,week-actions}.tsx`
**Test:** `WeekTest`, `WeekSignatureTest`, `Browser/AttendanceWeekTest`

**Interfaces — Consumes:** `WorkerSignIn::withKey()`. **Produces:** prop `week` (la forma que hoy devuelve `week.read`, o `null`).

- [ ] Confirmar y objetar aceptan como lector a `WorkerSignIn::withKey()`, además de `PunchMemory::readerOf` (que caduca a los `attendance.punch.remember_minutes`). Test: con sesión de llave, a `remember_minutes` + 1 confirmar sigue empezando el acta.
- [ ] Tests: con sesión de llave, `week.show/{start}` trae `week` y deja `PunchMemory::rememberWeek`; sin sesión o con sesión de enlace, `week === null`; otra empresa 404; confirmar tras ver por sesión sigue pidiendo firma.
- [ ] Pantalla: cambiar de semana es una visita Inertia; el pie dice «Confirmar mi semana» y «No estoy de acuerdo», sin los pasos «Lea / Firme»; confirmada, sin pie.
- [ ] Browser: sesión caducada a media navegación muestra «Vea su semana». Verde y commit.

### Task 5a: Barra, Pendientes y Cuenta

**Files:** Create `WorkerAccess/Contracts/PortalFrame.php`, `WorkerAccess/Data/PortalFrameData.php`, `resources/js/components/humetria/{portal-tab-bar,portal-section-list}.tsx` (salen de `worker-access/{portal-tab-bar,home-sections}.tsx`), `pages/worker-access/{pending,account}.tsx` · Delete `components/worker-access/portal-tab-content.tsx` · Modify `routes/worker-access.php`, `HomeController`, `Attendance/Support/PunchWorkerSection.php`, `home-{screen,account,pending,start}.tsx`
**Test:** `HomeTest`, `PunchWorkerSectionTest`, `Browser/WorkerEntryTest`

**Interfaces — Produces:**
- `PortalFrame::links(): PortalLinks{homeUrl, weekUrl:?string, pendingUrl, accountUrl}`; `homeUrl` es `punch.show` con asistencia y `worker.home` sin ella
- `PortalFrame::for(WorkerIdentity $person): PortalFrameData{links, sections, pending:int}`
- Rutas `worker.pending` y `worker.account` (con `RequireWorkerSession`)
- `<PortalTabBar current="home|week|pending|account" frame={…} />` en el hueco `bar` de `WorkerFrame`

**A dónde va cada cosa del inicio de hoy:** crear llave (`keyUrl`, `hasKey`), preparar marcar sin internet (`deviceKey`) y «Salir» (`leaveUrl`) → Cuenta. Las secciones y su conteo → Inicio y Pendientes. La oferta de avisos (`PushOffer`) → se queda en Inicio (tarea 5b la monta en Marcar desde la página, no desde un componente de `attendance`).

- [ ] Tests: Pendientes lista la semana por confirmar y el acuerdo sin firmar (si ya lo lista otra sección, no se duplica); sin sesión, `pending` y `account` mandan a entrar; la cuenta no trae «Mis marcas».
- [ ] Implementar. `visitPage()` de las dos páginas nuevas. Verde y commit.

### Task 5b: Marcar es el Inicio

**Files:** Modify `HomeController`, `MarkController::show`, `pages/attendance/{punch,week}.tsx` (la página compone barra, secciones y `PushOffer`; los componentes de `attendance` no importan de `worker-access`)
**Test:** `HomeTest`, `PunchTest`, `InstallableAppTest`, `Browser/{WorkerEntryTest,AttendancePunchTest}`

- [ ] Tests: `/me/{slug}` con sesión y asistencia redirige a `punch.show`; sin asistencia se queda; sin sesión, con o sin cookie, sigue siendo la entrada que no nombra a nadie (sin ciclo con `RequireWorkerSession`); entrar desde `pending` o `account` regresa ahí (`IntendedDestinationTest`); `punch.show` con sesión trae `frame` con secciones y conteo; reconocida sin sesión, solo las direcciones de la barra (`PortalFrame::links()`); desconocida, nada; los accesos del manifest siguen abriendo.
- [ ] Sin ciclo: con sesión, `enterUrl` de Marcar apunta a `worker.account` (donde se crea la llave), no a `worker.home`. Test con una persona que entró por enlace de RH y aún no tiene llave: llega a crearla en dos toques.
- [ ] `PushOffer` pasa a `components/humetria` solo si la regla de arquitectura lo exige para la página. Verde y commit.

### Task 6: El siguiente paso y sus confirmaciones

**Files:** Modify `resources/js/lib/attendance/next-step.ts`, `components/attendance/{punch-button,punch-ready,punch-screen-ready}.tsx`, `MarkController::show`/`store` · Create `components/attendance/punch-confirm-sheet.tsx`
**Test:** `tests/js/lib/attendance/next-step.test.ts`, `PunchTest`, `Browser/AttendancePunchTest`

**Interfaces — Produces:**
- `person = {name, next, hadBreak: boolean, early: boolean|null, returning: boolean}` con y sin sesión; `early` = faltan más de 60 min (`null` sin horario o descanso), lo calcula el servidor con `WorkedDay::hours()`, para que el margen cuadre con lo que ve RH
- Solo con sesión, además `{marks, workedMinutes, scheduledMinutes}` (para el texto)
- `suggestedSteps(day: {next, hadBreak, early, returning}): {primary: Step|null, others: Step[], confirm: MarkType[]}`

- [ ] `PunchTest`: `early` con 60 y 61 min restantes, sin horario y horario 0; sin sesión las props no traen marcas, horas ni minutos.
- [ ] Vitest: una prueba por fila de la tabla de la sección 4.
- [ ] La página recarga `person` al volver a primer plano (`visibilitychange`).
- [ ] Hoja de confirmación sobre `components/humetria/bottom-sheet.tsx`: título «¿Terminar su jornada?», «Lleva X de Y» (sin sesión, «Todavía no completa su jornada»), «No, volver». Confirmar llama al mismo `onMark`: una sola verificación.
- [ ] Browser: salir temprano pide confirmar y «No, volver» no registra nada; verificación cancelada deja el aviso «No se registró ninguna marca».
- [ ] Tras un rechazo de secuencia, el paso se redibuja con el `next` de la respuesta. Verde y commit.

### Task 7: Acuerdo antes de marcar y «Regresé a trabajar»

**Files:** Modify `MarkController::show` (prop `agreement: {version, body}|null` con sesión), `punch-screen.tsx` · Create `components/attendance/punch-return-form.tsx`, `lib/attendance/return-reason.ts`
**Test:** `PunchTest`, `AgreementSignatureTest`, `tests/js/lib/attendance/return-reason.test.ts`, `Browser/AttendancePunchTest`

- [ ] Tests: con sesión y sin aceptar, la página trae el acuerdo y no ofrece marcar; sin sesión no lo trae (llega con el rechazo, como hoy, ya con sesión).
- [ ] Jornada terminada y `returning`: botón secundario «Regresé a trabajar» → «¿Regresó a trabajar hoy?», motivo obligatorio, «Lo ve Recursos Humanos», «Marcar mi regreso», «Cancelar».
- [ ] `return_reason_required` desde cualquier entrada abre ese formulario sin perder el QR leído. Verde y commit.

### Task 8: «Identificarme», sin internet y textos

**Files:** Create `components/attendance/punch-identify.tsx` · Modify `MarkController::show` (prop `identify: {optionsUrl, enterUrl}` sin persona), `punch-screen.tsx`, `components/attendance/{punch-every-step,offline-punch}.tsx`, `hooks/use-offline-aware-punch.ts`, y los textos con «huella» sola: `entry-screen.tsx`, `proof-screen.tsx`, `proof-steps.tsx`, `link-problem.tsx`, `link-first-use.tsx`, `home-account.tsx`, `lib/worker-access/{entry,proof}.ts`, `punch-offline-form.tsx`
**Test:** `tests/js/lib/attendance/punch-offline.test.ts`, `Browser/{WorkerAppOfflineTest,AttendancePunchTest}`

- [ ] «Identificarme» usa la entrada con llave de hoy (`worker.enter.options`, `worker.enter`, `lib/worker-access/entry.ts`) y recarga Marcar conservando `q` (ignora el destino que devuelva la entrada); debajo, solo `LinkDeviceNote` («¿Aún no tiene su llave?», con su enlace a la entrada). Sin persona no se pinta nada más: ni botones de marca, ni Mi semana, ni ubicación, ni «sin internet», ni barra (Browser: afirmar que no aparecen). Sin rutas nuevas. Browser: teléfono nuevo → identificarse → marcar; con QR no se pierde el código; llave que no sirve muestra el error y deja pedir enlace.
- [ ] `punch-every-step` queda solo para sin conexión.
- [ ] Vitest: último dato del teléfono con menos de 16 h → su siguiente paso; más viejo o sin dato → Entrada/Salida con comidas plegadas.
- [ ] Implementar; «No soy» borra también ese dato. Sin conexión nada se bloquea.
- [ ] Cambiar textos e ícono de los botones. Verde y commit.

### Task 9: Recursos Humanos ve el regreso

**Files:** Modify `Attendance/Support/{PersonWeek,AuthorityCsv}.php`, `Actions/BuildAuthorityReport.php`, el detalle del día de la persona (`PersonPages` y `person-day-detail.tsx`), `Assistant/Support/Readers/AttendanceReader.php` y `Attendance/Contracts/AttendanceStanding.php`
**Test:** `PersonPageTest`, `AuthorityReportTest`, `AuthorityReportExportTest`, `tests/Feature/Assistant/AttendanceReaderTest.php` (nuevo), `LogPrivacyTest`

**Interfaces — Consumes:** `ReturnToWork::is()` (señal calculada, también para marcas sin conexión y de tableta).

- [ ] Tests: quien administra ve señal y motivo; quien solo consulta, la señal y las props no contienen el texto; reporte y CSV solo «Regresó a trabajar»; Humi solo el conteo; el motivo no aparece en logs ni bitácora; empresa B no ve nada de A.
- [ ] Implementar; revisar claro, oscuro y 375 px. Verde y commit.

### Task 10: Cierre

- [ ] `composer test:fast`, Pint `--test`, PHPStan, `npm run check`, `npm run types:check`, `npm run build` y los Browser tocados.
- [ ] Recorrer en el navegador (claro, oscuro, 375 px) cada tablero del lienzo y mandar capturas al dueño.
- [ ] `composer mutate -- --class=…` solo de las clases nuevas.
- [ ] Revisión de la rama completa. PR solo cuando el dueño diga «crea el PR».

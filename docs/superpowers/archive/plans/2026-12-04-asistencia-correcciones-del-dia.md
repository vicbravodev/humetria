# Asistencia: correcciones del día — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans (ejecución en esta sesión). TDD estricto.

**Goal:** Pedir y resolver las correcciones de un día completo, más cuatro ajustes de Asistencia.

**Architecture:** Una solicitud por marca con columna `day`; validación por lote en `CorrectedSequence`; RH lee y resuelve
por persona + día. Frontend: reglas puras en `lib/attendance`, componentes delgados.

**Tech Stack:** Laravel, Pest, Inertia + React (TS estricto), Vitest.

**Spec:** docs/superpowers/specs/2026-12-04-asistencia-correcciones-del-dia-design.md

## Global Constraints

- Textos: los del lienzo, es-MX; portal de «usted», panel de «tú». Código en inglés.
- PHPStan max y TS strictest sin supresiones; 300/100 líneas, complejidad 10, 3 parámetros.
- Append-only: nada borra ni edita una marca. Separación de funciones (`OwnRecord`) por cada solicitud del lote.
- Motivo y nota nunca en logs ni bitácora.
- Un commit por comportamiento, en verde, sin atribución. Sin push ni PR.

## Review Focus

- Turno nocturno olvidado (entrada 22:00 + salida 06:00 sin marcas): un solo día. → T5.
- Marca ya corregida entre pedir y resolver: `mark_changed`, nada se aplica. → T6.
- Pendiente inválido de antes (06:58): se puede rechazar solo y pedir 18:58. → T5, T6.
- Solicitud de la propia persona que resuelve dentro de un lote: no se resuelve nada. → T6.
- Ids de otra empresa dentro de las decisiones: 404, nada se aplica. → T6.

---

### T1: Línea del día
**Files:** `resources/js/lib/attendance/day-track-time.ts`, nuevo `day-track-labels.ts`, `components/attendance/day-track.tsx`; `tests/js/lib/attendance/`.
**Produces:** `trackWindow` con `from >= 0` si todo punto es >= 0; `trackTicks`/`clock` con hora 0–23 también en negativos;
`dayLabels(marks: {at-percent, time, label}[], width: number): {left, width, lane: 0|1, time, label}[]` (grupo: «a – b», «N marcas»).
- [ ] Pruebas: marca a 00:36 → `from 0`; punto −60 → etiqueta «23:00»; cuatro marcas en 7 min a 760 px → una etiqueta
  «00:36 – 00:43» / «4 marcas»; ninguna etiqueta de una misma franja se encima (≥ 8 px) a 300, 760 y 1100 px; una sola
  etiqueta más ancha que la línea no cicla.
- [ ] Código; `day-track.tsx` mide el ancho (patrón de `day-track-axis`). Commit.

### T2: Semana en curso
**Files:** `Support/WeekPeriod.php`, `Support/AttendancePages.php`, `lib/attendance/attention.ts`, componentes del resumen; tests `OverviewTest`, `PersonPageTest`, `WeekTest`, Vitest `attention`.
**Produces:** `asked('')` → semana en curso; props `lastClosed: {start, end, pending: int, disputed: int}` calculadas con la
misma función de estados que la semana mostrada (extraer de `index()`), de modo que el número sea el de la pestaña.
- [ ] Pruebas: sin `week` abre la semana en curso; la atención cita la última cerrada con sus conteos; semana mostrada
  cerrada no duplica el aviso; lunes por la mañana, filas «Sin marcas esta semana» «En curso». Commits.

### T3: «Últimas semanas»
**Files:** `Support/PersonWeeks.php`, `Support/PersonPages.php`, `components/attendance/person-weeks.tsx`, `person-week-row` de semanas, tipos.
**Produces:** `PersonWeeks::of(..., ?CarbonImmutable $hiredOn)`; fila con `state: 'no_marks'|'pending'|'open'|'away'|…`, `uncoveredDays: int`.
- [ ] Pruebas: ingreso 1 nov visto 4 dic → 6 semanas (límite: la semana que contiene el ingreso entra); semana previa con
  marcas se muestra; sin ingreso 8; cerrada sin marcas «no_marks»; con horario y módulo vacaciones cuenta días sin cubrir. Commit.

### T4: «Su horario empieza el…»
**Files:** `Support/AttendancePages.php`, `Support/PersonPages.php`, `person-week-row.tsx`, `person-schedule.tsx`, `person-week-notes`.
**Produces:** prop `scheduleStartsOn: string|null` (primer `valid_from` posterior a la semana, sin horario en ella).
- [ ] Pruebas: horario desde 4 dic visto en semana 23–29 → fecha y sin «Fijar horario»; sin ningún horario → null. Commit.

### T5: Pedir el día (servidor)
**Files:** migración `..._add_day_to_attendance_correction_requests.php`, `Data/CorrectionChange.php`, `Support/CorrectedSequence.php`,
nuevo `Support/CorrectionDay.php`, `Actions/RequestCorrection.php`, `AskCorrectionRequest`, `CorrectionRequestController`,
factory, `database/seeders/Demo/Stories/AttendanceStory.php`.
**Produces:** `CorrectionChange(?string $markId, MarkType $type, CarbonImmutable $at)`;
`CorrectedSequence::misfit(string $employeeId, list<CorrectionChange> $changes): ?array{type, at, previousType: ?MarkType, previousAt}`
(`follows()` queda como envoltura de un cambio);
`RequestCorrection::handle(string $employeeId, list<CorrectionChange> $changes, string $reason, ?string $credentialId = null): list<CorrectionRequest>`;
cuerpo HTTP `{credential, changes: [{mark_id, mark_type, proposed_at}], reason, start}`; razón nueva `sequence_invalid`.
`CorrectionRequest.day: CarbonImmutable|null`.
- [ ] Pruebas: cuatro cambios válidos → cuatro filas con el mismo `day`; salida 06:58 → `sequence_invalid`, cero filas;
  noche olvidada → un `day`; nocturno 00:10 con turno de 23:00 → día anterior; pendiente del día cuenta (con 06:58
  pendiente, pedir otra marca incompatible falla); pendientes 3 + salida 18:58 pasa; `too_many_pending` con 8 + 3; dos
  cambios a la misma marca → `already_requested`; relleno de `day` en filas viejas (las cuatro del caso real). Commits.

### T6: Resolver el día (servidor)
**Files:** `Actions/ResolveCorrection.php`, `ResolveCorrectionRequest`, `CorrectionController`, `routes/attendance.php`.
**Produces:** `ResolveCorrection::handle(array<string,bool> $decisions, int $userId, ?string $note): list<CorrectionRequest>`;
`POST admin/{tenant}/attendance/corrections/resolve` (`tenant.attendance.corrections.resolve`) con
`{decisions: [{id, approve}], note}`; nota obligatoria si algo se rechaza; sustituye approve/reject.
- [ ] Pruebas: aprobar las cuatro (06:58 corregida a 18:58) en una vez; aprobar subconjunto en orden; subconjunto en
  desorden → `sequence_invalid`, nada cambia; rechazar una deja tres pendientes; un solo `CorrectionResolved` y un job;
  Review Focus 2, 4 y 5; bitácora por solicitud. Commits.

### T7: Cola y conteos por día
**Files:** `Support/CorrectionPages.php`, `Support/CorrectionPreview.php`, nuevo `Support/CorrectionDays.php` (consulta agrupada),
`AttendancePendingWork`, `AttendancePages`, `PersonPages`, `Assistant/.../AttendanceReader.php`.
**Produces:** props `requests: Paginated<{id, person, day, ageDays, status: 'pending'|'approved'|'partial'|'rejected', items: [{id, type, requestedAt, previousAt, status, reason, note}]}>`;
`detail` = fila + `record: [{id, type, time, nextDay}]`, `effect`, `support`, `resolvedBy`, `resolvedAt`.
- [ ] Pruebas: un renglón por persona+día; `?request=<id de cualquiera>` selecciona su día; pestañas según la regla de la
  spec; paginación 25 días; PendingWork y Humi cuentan días; título «Corrección del D MMM · N marcas»; viewer sin motivo ni
  nota; consultas fijas. Commits.

### T8: Portal
**Files:** `lib/attendance/day-sequence.ts` (misma tabla de casos que Pest), `correction.ts`, `week-day.tsx`, `week-mark`,
`correction-sheet/form` (hoja del día), `week-requests`, `punch-correction`, `PersonWeek::requests` (+`day`, `previous`).
- [ ] Vitest: secuencia (incluye la regla de 16 h), cuerpo del lote, mensaje «Su salida (06:58) queda antes de…», estado
  agrupado «Aprobada en parte». Componentes según tableros 01. Commits.

### T9: Panel de RH
**Files:** `pages/attendance/corrections.tsx`, `components/attendance/correction-*`, `lib/attendance/correction-{effects,queue,blocks}.ts`, tipos.
- [ ] Vitest de decisiones por marca (botones «Aprobar las 4 marcas» / «Rechazar las 4» / «Aprobar N y rechazar M»,
  bloqueo) y componentes según tableros 02–04. Commits.

### T10: Norma, navegador y diseño
- [ ] Párrafo en `docs/normas/jornada/criterios.md` 5.4; pruebas Browser actualizadas; `/impeccable critique` y `polish`;
  navegador claro/oscuro a 320–2000; lienzo al día; `/design-sync` si cambió el DS. Commit.

### T11: Cierre
- [ ] Pint, PHPStan, `npm run check`, `types:check`, `composer mutate:changed`. Revisión final.

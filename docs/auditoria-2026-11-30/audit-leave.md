# Auditoría del módulo Leave (vacaciones y permisos)

Alcance: `app/Modules/Leave` contra `docs/normas/vacaciones/criterios.md` y la LFT (arts. 74, 76, 78, 79, 80, 81).
Solo lectura. No corrí tests: en el worktree no hay `vendor/`. Las fechas de festivos las verifiqué recalculándolas aparte.

## Crítico

Ninguno.

## Alto

### A-1. Si se corrige el año de ingreso o de antigüedad, se otorga dos veces el mismo aniversario (o se pierde un periodo)

- **Archivo:** `app/Modules/Leave/Actions/GrantEntitlements.php:130-139` (y `:102-106` en `grantFor`), `app/Modules/Leave/Actions/GrantEntitlement.php:42`. La única llave es `leave_entitlements_one_per_year_of_service` (`tenant_id, employee_id, years_of_service`).
- **Escenario:** la empresa empieza a usar Vacaciones el 2025-01-01. Ana tiene `hired_on` 2020-06-01. El 2025-06-01 se le otorga el año 5 (20 días). En 2026, RH corrige la fecha de ingreso a 2019-06-01 (`EmployeeRequest` permite editar `hired_on` y `seniority_on`). En la siguiente corrida de las 00:30, `PeriodWindow::anniversaries(2019-06-01, 2025-01-01, hoy)` devuelve el 2025-06-01 como **año 6**. Como `had[6]` no existe, se otorga otro periodo con el mismo aniversario (22 días). El 2026-06-01 llega el año 7 (22 días). Termina con 20 + 22 + 22 = 64 días por dos aniversarios; lo correcto son 22 + 22 = 44, así que le sobran 20 días.
- **Al revés (ingreso corregido a 2021):** el 2025-06-01 se vuelve el año 4 y se otorga de nuevo (18 días). Como el año 5 ya existe, el 2026-06-01 no da nada. Los días del 2026 se adelantan un año y quedan con la ventana de disfrute y la prescripción equivocadas (C-09, C-11).
- **Reingreso con fecha nueva:** a quien regresa y RH le pone el nuevo `hired_on`, su nuevo año 1 choca con el año 1 de la relación anterior. Ese año no se otorga y pierde 12 días.
- El test `does not grant a second period of the same year when the hire date is corrected afterwards` solo cubre cuando se corrigen los días (2024-03-15 → 2024-03-10), no el año.
- **Impacto:** saldos inflados o desfasados, constancias art. 81 duplicadas y un finiquito (pendientes) mal calculado. Pega justo en el alta de un cliente nuevo, que es cuando se corrigen fechas mal capturadas.
- **Arreglo sugerido:** no otorgar si ya existe un periodo con ese `anniversary_on`. Cuando cambie la fecha de inicio con periodos ya otorgados, que RH lo concilie a mano: bloquearlo o marcarlo para revisión, no recalcularlo solo.
- **CONFIRMADO** (trazado de punta a punta).

## Medio

### M-1. Los días adelantados nunca se descuentan al aprobar la siguiente solicitud

- **Archivo:** `app/Modules/Leave/Actions/DecideRequest.php:96-101` (`charge`) y `app/Modules/Leave/Support/Approval.php:20-25`. La asignación solo mira `Balances::of`, que son los periodos, e ignora `Balances::advanced`.
- **Escenario:** política con `allows_advance`. Juan ingresó el 2026-01-10. En julio de 2026 se le aprueban 5 días adelantados: un asiento de −5 sin periodo. El 2027-01-10 recibe su periodo de 12. Su saldo real es 7, y así lo muestran el panel y el portal. Pide 12 días: `Approval::assess` ve 12 en el periodo, da la solicitud por cubierta y la aprueba **sin pasar por el candado de `allowsAdvance`, sin `leave.advance_authorized` en la bitácora y sin `authorized_by`**. Queda en −5 otra vez. Si mientras tanto la política dejó de permitir adelantos, o Juan se cambió a la política «Ley», igual se aprueba. El adelanto nunca se «paga» con el periodo nuevo.
- **Impacto:** se rompe C-17 (todo día adelantado necesita que la política lo permita y queda registrado quién lo autorizó). La empresa puede conceder más días de los generados sin quedar registrado. Además, la pantalla de aprobación dice que cabe cuando el saldo neto no alcanza.
- **Arreglo sugerido:** en `Approval::assess`, descontar el adelanto pendiente del total disponible y tratar la diferencia como `shortBy`. También se puede compensar el adelanto contra el periodo nuevo con un asiento al otorgarlo.
- **CONFIRMADO.**

### M-2. Al reactivar a alguien se le otorgan los aniversarios del tiempo en que no trabajó

- **Archivo:** `app/Modules/Leave/Listeners/GrantOnHire.php:28` → `GrantEntitlements::grantFor` (`:102-106`).
- **Escenario:** María ingresó el 2024-02-01 y salió el 2026-06-30 (finiquito liquidado). Se reactiva el 2027-09-01 sin cambiar `hired_on`. `grantFor` le otorga de inmediato el año 3 con aniversario 2027-02-01 (16 días), aunque ese «año de servicios» no lo trabajó (art. 76).
- **Impacto:** días otorgados sin derecho cuando la reactivación es un reingreso y no la corrección de una baja por error. El sistema no distingue un caso del otro. Si RH corrige la fecha para evitarlo, cae en A-1.
- **Arreglo sugerido:** cuando ya hay un finiquito liquidado, no otorgar aniversarios entre la baja y el reingreso sin que RH lo confirme (o pedir la fecha de antigüedad reconocida al reactivar).
- **PLAUSIBLE.** Depende de si la empresa reconoce la antigüedad anterior; el código no lo pregunta.

## Bajo

### B-1. Si se agregó un festivo después de crear la solicitud, el recorte por baja devuelve días de más

- **Archivo:** `app/Modules/Leave/Actions/TrimRequestsAfter.php:61-62`. `kept` se calcula con los festivos y la semana laboral de **hoy**; `working_days` se calculó al crear la solicitud.
- **Escenario:** solicitud del lunes 2026-12-07 al viernes 2026-12-18, de 10 días hábiles. Después la empresa agrega el 2026-12-08 como festivo. Baja efectiva el 2026-12-11: `kept` = 4 (días 7, 9, 10 y 11) y `returned` = 10 − 4 = 6. Con el conteo con el que se cargó la solicitud, debieron conservarse 5 días y devolverse 5. Sale un día de más en los pendientes del finiquito. Pasa lo mismo si la política cambió de L–V a L–S.
- **Impacto:** el finiquito sale con 1 o 2 días de más. C-04 dice que un festivo agregado después no cambia una solicitud ya creada.
- **Arreglo sugerido:** calcular `returned` como el conteo de `(efectiva+1 … ends_on)` y no como `working_days − kept`, o congelar los festivos de la solicitud.
- **CONFIRMADO.**

### B-2. El proporcional no cuenta el día de la baja (el código sigue el criterio; quizá el criterio contradiga la LFT)

- **Archivo:** `app/Modules/Leave/Support/ProportionalDays.php:22` (`diffInDays`), que sigue a C-07: «del 15 de marzo al 14 de julio son 121 días».
- **Escenario:** el último aniversario fue el 2026-03-15, el año en curso da 22 días y la baja es el 2026-07-14. La persona trabajó del 15 de marzo al 14 de julio, que son 122 días, pero se cuentan 121: 22 × 121 / 365 = 7.29 en lugar de 7.35.
- **Impacto:** unas centésimas de día en contra de la persona en cada finiquito. El art. 79 habla de una remuneración «proporcionada al tiempo de servicios prestados», y el día de la baja normalmente sí se trabaja.
- **Arreglo sugerido:** que el dueño decida en el criterio si cuenta ambos extremos (`+1`). Si lo cambia, se cambian el criterio y el test.
- **PLAUSIBLE** (es una interpretación; el código cumple el criterio tal como está escrito).

## Lo que revisé y está bien

- **Tabla art. 76 (C-01):** `StatutoryDays::current` da 12/14/16/18/20, 22 del año 6 al 10, 24 del 11 al 15, 26 del 16 al 20 y 34 a partir del 36. `intdiv(y−1, 5)` equivale a `⌈(y−5)/5⌉`. El criterio cuadra con la LFT de 2023.
- **Tabla anterior (C-02):** 6/8/10/12, 14 del año 5 al 9, 16 del 10 al 14. Corte por aniversario antes del 2023-01-01. Cuadra con la LFT de 2022.
- **Festivos art. 74:** primer lunes de febrero, tercer lunes de marzo y tercer lunes de noviembre bien calculados. En 2026 caen el 2 de febrero, el 16 de marzo y el 16 de noviembre; en 2027, el 1 de febrero, el 15 de marzo y el 15 de noviembre. El 1 de octubre sale en 2024, 2030 y 2036. También están el 1 de enero, el 1 de mayo, el 16 de septiembre y el 25 de diciembre. Los festivos se toman de cada año que cruza el rango de la solicitud.
- **Zona horaria:** «hoy» siempre sale de `PeriodWindow::today()` (America/Mexico_City). Los comandos corren a las 00:30 y 00:40 con `->timezone(display_timezone)`, así que no hay desfase con UTC. Las fechas son `immutable_date`.
- **29 de febrero y fin de mes:** `addYearsNoOverflow` y `addMonthsNoOverflow` se calculan siempre desde la fecha de inicio (sin arrastre año con año): 6 meses (C-09), 18 meses (C-11) y caducidad de extras (C-14).
- **Otorgamiento idempotente:** con candado por persona y revisión dentro de la transacción. Repone los días que el job no corrió. Nunca otorga antes de `tracking_since`, que se fija al activar y no se edita.
- **Saldos iniciales:** solo antes del arranque, sin duplicados en el archivo ni contra lo ya cargado, con un tope de días por año y la tabla del aniversario.
- **Prima:** el piso de 25 % está en la validación y en un CHECK de la base. Los renglones de una política no pueden bajar de la ley (se valida contra el año máximo del rango) y no se traslapan.
- **Conteo de días de una solicitud:** semana de la política (L–V o L–S), sin festivos de ley ni de la empresa. Se rechaza si da 0 días, si se traslapa con otra o si pasa de 366 días.
- **Cancelar devuelve los días** con asientos de ajuste ligados a la solicitud, también los adelantados. El libro es de solo inserción (trigger).
- **Baja (C-07):** cancela lo futuro, recorta lo que cruza la fecha, anula los periodos posteriores con ajuste y nota, y la reactivación los restaura. El proporcional se calcula desde el último aniversario (o el ingreso), con tope de 365 y dos decimales. La liquidación es única y avisa si hay diferencia.
- **Días extra:** caducan al día siguiente de su fecha y solo el tramo extra; el legal nunca caduca. El tope de arrastre se aplica antes de crear el periodo nuevo. El aviso de caducidad sale una sola vez.
- **Escalamiento a RH:** después de 3 días hábiles L–V sin festivos, contados desde `requested_on` (C-18).

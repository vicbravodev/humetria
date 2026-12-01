# Auditoría: módulo Attendance contra `docs/normas/jornada/criterios.md`

Solo lectura, rama `claude/fable-project-audit-7b67af` (main en 4bd93da61). No se corrieron tests: todo se trazó en el código.
Rutas relativas a `app/Modules/Attendance/` salvo que se diga otra cosa.

## Crítico

Ninguno.

## Alto

### A1. Un turno nocturno que entra después de medianoche se cuenta en el día siguiente: un día queda vacío y el otro con doble turno
- **Dónde:** `Support/EffectiveMarks.php:201` (el día lo decide la fecha local de la **marca de entrada**), `Support/WorkedDay.php:35-58` (horario y retardo se leen con esa fecha).
- **Escenario:** horario nocturno con entrada a las 23:00 de lunes a sábado, 7 h por día. El lunes la persona llega tarde y marca entrada el **martes a las 00:10** (México), y sale a las 07:00. El martes entra a las 23:00 como siempre.
  - `group()` pone la entrada de las 00:10 en el **martes**. El lunes queda con 0 min trabajados y sin marcas.
  - El martes junta los dos turnos: 6 h 50 + 7 h = **13 h 50 trabajadas contra 7 h programadas**, o sea 6 h 50 de extra en un solo día. Salen los avisos «Más de 12 h trabajadas (art. 68)» y «Más de 4 h extra en el día (art. 66)».
  - El retardo de 70 min no se ve. Se compara contra las 23:00 del **martes** y da negativo, así que queda en 0.
  - Con Vacaciones y permisos, el lunes es «día sin cubrir» y la semana no se puede confirmar.
  - Pasa lo mismo al revés: un turno que empieza a las 00:00 y la persona marca a las 23:55 cae en el día anterior. Si ese día es de descanso, sus horas se cuentan como «día de descanso trabajado».
- **Impacto:** el reporte para la autoridad y «Mi semana» muestran horas extra que no existieron y ocultan el retardo real. Si la persona confirma esa semana, el error queda como prueba plena (1.3). En una empresa con turno de noche esto pasa cada semana.
- **Arreglo:** asignar la entrada al día cuyo horario de entrada está más cerca, con una ventana de ±N horas sobre `starts_by_weekday`, en vez de usar la fecha calendario de la marca.
- **CONFIRMADO** (trazado en `group()` → `WorkedDay::hours()` → `HoursCalculator::week()`).

### A2. Olvidar la salida obliga a registrar una jornada de 24 h al día siguiente
- **Dónde:** `Enums/MarkType.php:22-28`, `Actions/RecordMark.php:72-87`, `Support/PunchDay.php:28-40`.
- **Escenario:** el lunes la persona marca entrada a las 08:00 y olvida la salida. El martes a las 08:00 no puede marcar entrada: `allowedAfter(Start)` solo permite pausa o salida, y la entrada se rechaza con `day_already_open`. Su único camino en Marcar es pulsar «Salida» y después «Entrada».
  - Así queda un lunes de **08:00 a 08:00 del martes: 1 440 min trabajados**.
  - Contra 480 programados son 960 min de extra (en 2026: 540 dobles y 420 triples). Se encienden los avisos de más de 12 h, más de 4 h extra en el día, tope semanal rebasado y más de 4 h triples.
  - El día tiene salida, así que `ConfirmWeek::blocker` no lo detiene y la semana se puede **confirmar** así.
  - La alternativa es no marcar y pedir una corrección. Mientras RH no la aprueba, la llegada del martes no queda registrada. Agregar la salida del lunes después de que ya existe la salida del martes se rechaza con `sequence_invalid` (`CorrectedSequence`). RH tiene que **mover** la salida del martes al lunes, cosa que no es obvia.
- **Impacto:** cada salida olvidada, algo de todos los días en una plantilla real, produce un día de 24 h con 16 h extra en el registro y en el CSV para la STPS, y RH tiene que limpiarlo a mano. Si se confirma, la empresa queda con prueba plena de 16 h extra que no se trabajaron.
- **Arreglo:** cuando la entrada abierta tiene más de X h (por ejemplo 16), permitir una entrada nueva, dejar el día anterior como «Sin marca de fin» y abrir de una vez la solicitud de corrección.
- **CONFIRMADO.**

### A3. El criterio 2.9 contradice el art. 61: los turnos nocturno y mixto no generan extra por pasar de 7 h o 7 h 30
- **Dónde:** `Support/HoursCalculator.php:24-48` (`$shift` no se usa), `Support/LegalLimits.php:30-35` (48 h a la semana para todos los turnos), `Support/ScheduleInput.php:33` (hasta 720 min ordinarios por día).
- **Escenario:** una persona de turno nocturno programada 6 × 8 h (48 h) en 2026 trabaja exactamente eso. El código no le cuenta horas extra. El art. 61 del decreto fija «siete [horas] la nocturna», así que la lectura estricta da 1 h extra por día, **6 h a la semana pagadas al doble**. Que el máximo semanal nocturno sea de 42 h (6 × 7) es una inferencia, no texto de la ley. La distribución por acuerdo del art. 58 (2.6) no se cuestiona aquí: el punto es solo el tope diario por tipo de turno.
- **Impacto:** a la empresa no le aparece la deuda de horas extra de su turno nocturno o mixto, y el reporte para la autoridad dice «0 extra» donde la STPS o un tribunal pueden ver extra. El criterio mismo lo marca como «⚠ pendiente del usuario» desde v0.3, pero el código ya se comporta así en producción.
- **Arreglo:** decidirlo antes del primer cliente. Si se adopta la lectura del art. 61: tope diario por `ShiftType` y máximo semanal de 6 × 7 h (nocturna) y 6 × 7.5 h (mixta), topado al del año.
- **CONFIRMADO** en el código (sigue al criterio); el defecto legal del criterio frente a la LFT es **PLAUSIBLE** (depende de la interpretación, igual que M5).

## Medio

### M1. La prima dominical (criterio 2.5, art. 71) no se calcula ni se señala
- **Dónde:** `Support/HoursCalculator.php`, `Actions/BuildAuthorityReport.php`, `Support/AuthorityCsv.php:20-27`. En el módulo no hay ninguna referencia a domingo ni a prima.
- **Escenario:** una persona con descanso el lunes trabaja el domingo 8 h. El reporte y el CSV dicen «Ordinarias 480». No hay columna, aviso ni conteo de domingos trabajados.
- **Impacto:** el criterio 2.5 está en la sección «Qué calcula Humetría», pero el código no lo hace. RH no tiene el dato para pagar el 25 % adicional y el reporte no lo muestra.
- **Arreglo:** agregar «Domingo trabajado» por día (aviso más columna en el CSV), o mover 2.5 a «fuera de alcance» con su razón.
- **CONFIRMADO.**

### M2. Trabajar en día festivo (arts. 74 y 75) se cuenta como jornada ordinaria y el criterio no lo trata
- **Dónde:** `Support/HoursCalculator.php:36-54`, `Support/WorkedDay.php:35-39`. Los festivos solo se usan en `WeekCompleteness.php:52` para no exigir marca.
- **Escenario:** el 1 de enero, programado 8 h, la persona trabaja 8 h. Salen «Ordinarias 480», sin aviso y sin separarlo, igual que un día normal. El art. 75 obliga a pagarlo doble además del salario.
- **Impacto:** RH no se entera de quién trabajó un festivo, y el reporte lo presenta como jornada ordinaria. El criterio 2.9 separa el día de descanso (art. 73) pero no menciona el festivo: es un hueco del criterio frente a la LFT.
- **Arreglo:** agregar al criterio «festivo trabajado» como el día de descanso: minutos aparte más un aviso en el día.
- **CONFIRMADO** (hueco del criterio y del código).

### M3. Se acepta un horario sin día de descanso (art. 69), y quien no tiene horario se calcula con 7 días laborables
- **Dónde:** `Support/ScheduleInput.php:32-33` (los siete días pueden ser > 0), `resources/js/components/attendance/schedule-warnings.tsx:27-30` (sin aviso de descanso), `Support/WorkedDay.php:35-36` (sin horario: 480 min cada día y ningún descanso).
- **Escenario:** RH guarda 7 × 6 h (42 h). El formulario no avisa nada. Si la persona trabaja los 7 días, ninguno es descanso, así que el domingo no va a «Día de descanso» (art. 73) y nada señala que se violó el art. 69. Lo mismo con «Sin horario»: 7 días de 8 h dan 48 h ordinarias y 8 h extra, y nunca «descanso trabajado».
- **Impacto:** el sistema acepta y documenta un horario ilegal, y el trabajo del 7.º día se paga como extra (o como ordinario) y no con el doble del art. 73.
- **Arreglo:** exigir, o por lo menos avisar en el formulario y en el reporte, al menos un día con 0 min por cada 6 trabajados.
- **CONFIRMADO.**

### M4. Una corrección pedida sobre una marca tomada en otro huso horario se guarda corrida por la diferencia de zona
- **Dónde:** `Http/Controllers/CorrectionRequestController.php:50-51` (`proposedAt($timezone)` con la zona del **centro de la persona**), mientras el formulario muestra la hora en la zona de la marca (`Support/PersonWeek.php:145,151`; `correction-form.tsx:29` arranca con `ask.time`). RH la ve en dos zonas distintas (`Support/CorrectionPages.php:125` y `:127`).
- **Escenario:** una persona de un centro en CDMX (UTC−6) viaja a un centro en Tijuana (UTC−8 en noviembre). Marca entrada a las 08:00 de Tijuana y su semana dice «08:00 · hora de Tijuana». Pide corregirla a 07:50. El servidor lee 07:50 de CDMX, que son las **05:50 de Tijuana**. RH ve «antes 08:00, pide 07:50», cree que son 10 minutos y aprueba. Quedan 2 h 10 trabajadas de más. `CorrectMarkDirectly` sí usa `$original->timezone`. La solicitud de la persona no.
- **Impacto:** horas y extra infladas o recortadas por 1 a 3 h en empresas con centros en Tijuana, Hermosillo, Chihuahua o Cancún. Además RH aprueba sin ver el cambio real.
- **Arreglo:** interpretar `proposed_at` en la zona de la marca original (o en la del día) y mostrar las dos horas en esa misma zona.
- **CONFIRMADO.**

### M5. Una semana que cruza el año usa los límites del año de su lunes
- **Dónde:** `Support/PersonWeek.php:83`, `Support/TeamWeek.php:54`, `Actions/BuildAuthorityReport.php:207,209` (`CarbonImmutable::parse($monday)->year`).
- **Escenario:** la semana del lunes 28 de diciembre de 2026 al domingo 3 de enero de 2027. Si la persona trabaja 6 × 8 h, de lunes 28 a sábado 2, el código usa 48 h y no hay extra. El transitorio segundo dice «a partir del 1 de enero del año que corresponda» las 46 h de 2027, y con 46 serían 2 h extra. Esto se repite cada fin de año hasta 2030 (46→44→42→40).
- **Impacto:** la primera semana del registro obligatorio (1 de enero de 2027) sale con el límite viejo, y el criterio 2.1 no dice qué año manda en una semana partida. La lectura más favorable a la persona trabajadora (art. 18) sería el límite menor.
- **Arreglo:** escribir la regla en 2.1 (por ejemplo, el año del domingo o el límite menor) y aplicarla en los tres llamados.
- **CONFIRMADO** en el código; el defecto legal es **PLAUSIBLE** (depende de la interpretación).

### M6. RH no puede agregar una marca que falta: el último día de quien se dio de baja queda abierto y en 0 h para siempre
- **Dónde:**
  - `routes/attendance.php:51-62`: RH solo aprueba o rechaza solicitudes y corrige o anula marcas que ya existen (`MarkCorrectionController` → `CorrectMarkDirectly`, que exige una marca vigente).
  - `Actions/RequestCorrection.php:49`: solo una persona **activa** puede pedir corrección.
  - Solo `RecordMark`, `RecordOfflineMark`, `CorrectMark` y `ResolveCorrection` crean marcas.
- **Escenario:** la persona marca entrada el viernes 08:00, no marca salida y la dan de baja ese mismo día. Ella ya no puede pedir la corrección, y RH no tiene cómo agregar la salida. Solo puede anular o mover la entrada.
  - Ese viernes queda para siempre con «Sin marca de fin» y 0 min trabajados en el reporte para la autoridad.
  - Su semana no se puede confirmar (`day_open`) y no hay quien la confirme.
  - Lo mismo pasa con una persona activa que no pide la corrección: RH depende de ella.
- **Impacto:** el registro que se entrega a la STPS (1.1, «inicio y finalización») queda incompleto justo en las bajas, que es cuando más se disputa. Los minutos trabajados de ese día no aparecen en el cálculo de su finiquito.
- **Arreglo:** una acción de RH «Agregar marca» con motivo, como `ResolveCorrection::apply` sin solicitud, que también sirva para personas dadas de baja.
- **CONFIRMADO.**

## Bajo

### B1. Anular una marca (corrección sin hora) no revisa la secuencia
- **Dónde:** `Actions/CorrectMarkDirectly.php:60` (`CorrectedSequence::follows` solo corre cuando `$at !== null`). `ConfirmWeek::blocker` (`Actions/ConfirmWeek.php:110-116`) solo mira la **última** marca de la semana.
- **Escenario:** RH anula la salida del lunes 17:00 cuando ya existe la entrada del martes. El lunes queda con entrada y sin salida, 0 min, y «Sin marca de fin». En una empresa sin Vacaciones y permisos (donde no se calcula `uncovered`), la semana se puede confirmar con un día de 0 h que sí se trabajó. Si se anula la última salida, la persona queda con el día abierto y solo puede marcar «Salida».
- **Impacto:** el registro queda incoherente sin aviso al anular. Requiere una acción de RH, por eso es Bajo.
- **Arreglo:** pasar la anulación por `CorrectedSequence` (o pedir confirmación cuando deja un día sin cierre) y bloquear `day_open` en cualquier día de la semana, no solo en el último.
- **CONFIRMADO.**

### B2. En el reporte, un turno de noche en curso aparece como «Sin marca de fin» después de medianoche
- **Dónde:** `Actions/BuildAuthorityReport.php:520-521` («En curso» solo si la fecha del día es **hoy**). «Mi semana» sí da por abierto el día de ayer (`Support/PersonWeek.php:46,66`).
- **Escenario:** la persona entra el lunes a las 22:00. RH abre el reporte el martes a las 02:00: el día del lunes sale con «Sin marca de fin», suma en `withoutEndDays` y la persona aparece entre los señalados (`ReportPages.php:121-128`), aunque sigue trabajando.
- **Impacto:** falsos avisos en el reporte para quien trabaja de noche.
- **Arreglo:** usar la misma regla que `PersonWeek`: un día de hoy o de ayer cuya última marca es la última de la persona está en curso.
- **CONFIRMADO.**

### B3. El panel de Asistencia no cuenta las horas trabajadas en día de descanso
- **Dónde:** `Support/AttendancePages.php:111-112,124-126` (solo pasa `ordinaryMinutes` y `overtimeMinutes`), `resources/js/components/attendance/week-panel.tsx:53` («trabajadas» = ordinarias + extra), `person-week-row.tsx:34` (`hoursSplit`).
- **Escenario:** una persona trabaja 8 h solo en su día de descanso. En el panel de la semana aparece «Sin horas», y el total del equipo tiene 8 h menos.
- **Impacto:** RH no ve justo las horas que el art. 73 manda pagar doble. El reporte y «Mi semana» sí las muestran, por eso es Bajo.
- **Arreglo:** pasar `restDayMinutes` y sumarlo al total con su propia etiqueta.
- **CONFIRMADO.**

## Lo que revisé y está bien

- Todo filtro de tiempo en SQL se ata en UTC (`->utc()`, `startUtc()`/`nextStartUtc()`). Revisé todo `app/Modules/Attendance` y `AttendanceReader` en busca de `whereDate`, `whereRaw`, `selectRaw`, `groupBy`, `date_trunc` y `::date`, y no hay ninguna agrupación por fecha en UTC. El único `::date` es el del reporte: `(marked_at at time zone timezone)::date`, por marca.
- `config/attendance.php` coincide con el criterio: 72 h, 35 días, 240 min, 30 min y 7 días (3.3.1 y 5.4), y 93/366 días en el reporte (6.1). En la migración, la tolerancia vale 10 por omisión con `CHECK` de 0 a 120 (2.6).
- La semana va de lunes a domingo en la zona del centro (`WeekPeriod`). Los días se agrupan por la fecha local de la entrada en la zona de cada marca, así que una marca a las 19:00 de México no se va al día siguiente.
- Un turno que cruza la medianoche (entrada 22:00 el lunes, salida 06:00 el martes) queda en el lunes, y el de domingo a lunes queda en la semana del domingo (`EffectiveMarks::group`, `TouchedWeeks`).
- Las horas se cuentan por instantes y no por reloj: el cambio de horario en la frontera da las horas reales. El minuto se trunca una sola vez por día.
- El reparto entre doble y triple es el mismo en `HoursCalculator` y en el reporte: el tope del año va a las extras más tempranas y el resto es triple. Los avisos de 12 h, 4 h al día, 4 días y tope semanal siguen 2.3, 2.4 y 2.9.
- El día de descanso trabajado va aparte y no cuenta para los topes, como dice 2.9.
- Marcas duplicadas: `MarkLock` más la secuencia impiden dos entradas por doble toque. La copia sin conexión de una marca en línea se descarta (`alreadyRecorded`).
- La hora sin conexión se acota como dice 3.3.1 (boleto, ventana del QR, marcas vecinas, 72 h, 35 días), y una llave revocada antes de la hora declarada se rechaza. El reloj del teléfono nunca es la hora contada.
- Vigencia del horario por fecha (`ScheduleTimeline`). Un cambio de horario a mitad de semana se lee día por día, y `SaveSchedule` no deja que un horario empiece dentro o antes de una semana confirmada u objetada.
- Correcciones: son marcas nuevas de solo inserción, se valida la secuencia al mover o agregar, y reabren las semanas que tocan en la misma transacción. Las horas se recalculan siempre desde las marcas (nada se guarda precalculado).
- Retardo: la tolerancia es inclusiva y solo informativa. No hay retardo en descanso, ausencia, sin hora de entrada ni fuera de su centro (2.6).
- Cierre nocturno por centro a su medianoche local (`DispatchCloseDays`/`CloseDays`): cierra el día de antier, así que un turno de noche no se marca como sin salida antes de tiempo. La semana de quien se dio de baja queda pendiente.
- El CSV protege contra inyección de fórmulas y da minutos y h:mm. El periodo se lee semana completa desde el lunes aunque empiece a mitad.

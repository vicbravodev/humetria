# Auditoría: exactitud normativa (NOM-035, NOM-037, Ley Silla, vacaciones, jornada)

Solo lectura. No se corrió ningún test: el worktree no tiene `vendor/`. CONFIRMADO = trazado leyendo el código de punta a
punta; PLAUSIBLE = depende de una lectura legal o de un dato que no pude comprobar.

Cómo está armado este archivo:

- **Resumen por severidad** (abajo): todos los hallazgos, una línea cada uno, con su sección de detalle.
- **Parte 1, NOM-035**: detalle completo (lo revisé yo directamente).
- **Anexos A, B y C**: detalle completo de Vacaciones, Asistencia y NOM-037 / Ley Silla (tres subagentes). Con ✔ marco los altos que volví a abrir yo en el código: ASI-A1 (`EffectiveMarks::group`), ASI-A2
  (`MarkType::allowedAfter`, `RecordMark::ensureFollows`, `CloseDay`), 037-A2 (`ComplianceRows.php:358`), 037-A3
  (`JoinRoster.php:52` es el único lugar que escribe `started_at`; `TrainingDue.php:75,96` descarta capacitaciones
  anteriores), SIL-A1 (`StartAssessment.php:44` y el filtro `nature_allows !== false` de `ComplianceRows.php:45`) y VAC-A1
  (solo el bucle de `GrantEntitlements.php:130-139`; el escenario completo es del subagente). El resto de los anexos no lo
  reverifiqué.

No hay ningún Crítico: la calificación de las Guías II y III, los puntos de corte, los reactivos invertidos, la regla de la
Guía I, la fórmula de la muestra, las tablas del art. 76 y los festivos están bien. Lo que falla son los **tableros y
expedientes que dicen «Cumple»** en casos que la norma no respalda, y dos bordes de asistencia que inventan horas extra.

## Resumen por severidad

### Crítico
Ninguno.

### Alto
| # | Hallazgo | Dónde | Estado |
|---|---|---|---|
| N35-1 | La ruta / inspección NOM-035 da por «vigente» una evaluación que no aplicó la guía que hoy le toca al centro (creció de ≤15 a 16+, o de ≤50 a 51+) | `Tenancy/Support/Nom035Stages.php`, `Nom035Rows.php`, `Nom035Route.php:78` | código CONFIRMADO, defecto legal PLAUSIBLE |
| N35-2 | La fila 5.5 (canalización Guía I) solo cuenta la última evaluación cerrada: ignora la campaña de solo Guía I por acontecimiento, la evaluación abierta y las anteriores, e imprime «Nadie espera valoración clínica» | `Tenancy/Support/Nom035Route.php:79`, `RoutePage.php:99` | CONFIRMADO |
| ASI-A1 | Turno nocturno: la entrada marcada después de medianoche se cuenta en el día siguiente; inventa horas extra y borra el retardo ✔ | `Attendance/Support/EffectiveMarks.php:201` | CONFIRMADO |
| ASI-A2 | Tras olvidar la salida, al día siguiente Marcar solo ofrece «Salida» (el cierre nocturno avisa pero no cierra el día); si la persona la toca queda una jornada de ~24 h con 960 min de extra, salvo que antes pida corrección ✔ | `Attendance/Enums/MarkType.php:22-28`, `Actions/RecordMark.php:72-87` | CONFIRMADO |
| ASI-A3 | El criterio 2.9 de jornada contradice el art. 61: turno nocturno de 8 h no genera extra | `Attendance/Support/HoursCalculator.php:24-48` | código CONFIRMADO, defecto legal PLAUSIBLE |
| 037-A2 | NOM-037 5.7: la fila de equipo sale «Cumple» con solo escribir por qué no se entregó ✔ | `Telework/Support/ComplianceRows.php:358` | CONFIRMADO |
| 037-A3 | NOM-037: la fecha de alta al padrón siempre es «hoy»; al cargar a quienes ya teletrabajan, 5.1 muestra altas falsas y 5.9 sale «Falta» aunque haya capacitación ✔ | `Telework/Actions/JoinRoster.php:52`, `Support/TrainingDue.php` | CONFIRMADO |
| SIL-A1 | Ley Silla: puestos marcados «la naturaleza no permite el asiento» nunca se evalúan y R2 sale «Cumple» ✔ | `Seating/Actions/StartAssessment.php:44`, `Support/ComplianceRows.php:45` | CONFIRMADO |
| VAC-A1 | Corregir el año de ingreso duplica un aniversario (días de más) o pierde un periodo ✔ | `Leave/Actions/GrantEntitlements.php:130-139`, `:102-106` | CONFIRMADO |

### Medio
| # | Hallazgo | Dónde | Estado |
|---|---|---|---|
| N35-3 | El método del informe 7.7 afirma «Se invitó a las N personas del centro» con el N congelado al lanzar, aunque hubo altas o bajas después; puede decir «las 20 personas… contestaron 22» | `Results/Support/ReportBuilder.php:138` (`method()`) | CONFIRMADO |
| VAC-M1 | Días adelantados nunca se descuentan al aprobar la siguiente solicitud (contra C-17) | `Leave/Actions/DecideRequest.php:96-101` | CONFIRMADO |
| VAC-M2 | Al reactivar a alguien se le otorgan los aniversarios del tiempo que no trabajó | `Leave` `GrantOnHire` → `grantFor` | PLAUSIBLE |
| ASI-M1 | Prima dominical: el criterio 2.5 dice que se calcula; no se calcula ni se señala | Attendance | CONFIRMADO |
| ASI-M2 | Festivo trabajado (arts. 74-75) se cuenta como jornada ordinaria, sin aviso | Attendance | CONFIRMADO |
| ASI-M3 | Se acepta un horario sin día de descanso (art. 69) | Attendance | CONFIRMADO |
| ASI-M4 | La corrección que pide la persona se lee en la zona del centro, no en la de la marca (2 h de corrimiento en Tijuana) | `Attendance/Http/Controllers/CorrectionRequestController.php:50-51` | CONFIRMADO |
| ASI-M5 | Semana que cruza el año usa los límites del año de su lunes (48 h vs 46 h en 2027) | Attendance | código CONFIRMADO, legal PLAUSIBLE |
| ASI-M6 | RH no puede agregar una marca faltante; el último día de una baja queda en 0 h en el reporte a la autoridad | Attendance | CONFIRMADO |
| 037-M1 | El listado 5.1 del expediente no trae género, actividades ni perfil de puesto y la fila dice «Cumple» | `Telework/Support/Dossier.php` | CONFIRMADO |
| 037-M2 | Texto de lactancia de la política: la empresa fija la modalidad (la norma dice que elige la trabajadora); 12 `TODO-LEGAL` sin validar, C-19 lo exige antes de producción | `Telework/Support/Writing/PolicyTemplate.php` | CONFIRMADO |
| SIL-M3 | R4: puesto B o C con área de descanso compartida sale «Falta asiento» | `Seating/Support/ComplianceRows.php` | CONFIRMADO |
| SIL-M4 | R9: una canalización vieja deja cumplido el renglón para siempre | `Seating/Support/ComplianceRows.php` | CONFIRMADO (umbral: PLAUSIBLE) |
| SIL-M5 | Cambiar piso o pausas de un puesto no marca reevaluación (contra C-07) | Seating | CONFIRMADO |

### Bajo
- N35-4: una evaluación cerrada con 0 respuestas deja la fila 7.1/7.9 en «Cumple» («contestaron 0 de 30»). Es decisión
  documentada (C-57), pero ante un inspector «vigente» con 0 respuestas no se sostiene; sugerencia: ámbar debajo de un
  umbral. `Tenancy/Support/Nom035Rows.php` (`evaluation()`). CONFIRMADO.
- N35-5: en evaluación por muestra con reemplazos, el informe sigue diciendo «muestra de {sample_size}» aunque se invitó a
  más. Mismo `method()`. CONFIRMADO.
- VAC-B1, VAC-B2, ASI-B1 a B3, SIL/037-B1 a B9: ver anexos.
- Para privacidad: `Telework/Support/Dossier.php:165` manda las notas de la Comisión al expediente aunque su comentario
  dice que nunca (lo reportó el subagente de NOM-037; no lo verifiqué).

---

## Parte 1. NOM-035 (detalle)

### N35-1 (Alto) La ruta da por vigente una evaluación con la guía equivocada para el tamaño actual · código CONFIRMADO, defecto legal PLAUSIBLE

Lo que hace el código está trazado. Que cruzar 15→16 o 50→51 obligue a evaluar antes de que venza el ciclo del 7.9 es una
lectura de la norma (num. 2 define las obligaciones por el tamaño del centro); ni la norma ni C-03 lo dicen expresamente:
lo decide el dueño y debería quedar como criterio. Busqué y no hay ningún aviso que compare la plantilla de hoy con las
guías de la última evaluación (`guides->for` solo se usa para aplicabilidad, borrador y lanzamiento;
`RemindNextEvaluations` solo avisa 60 días antes de los 2 años).

- **Dónde:** `app/Modules/Campaigns/Support/CompanyCampaignRecords.php` :116 (`cycle()`: «up_to_date» sale solo de `closed_at`
  + 2 años de la última evaluación cerrada, sin mirar qué guías aplicó); `app/Modules/Tenancy/Support/Nom035Route.php:78`
  (`onlyGuideOne` sale de la plantilla **de hoy**); `Nom035Stages::from` y `Nom035Rows::evaluation()` / `program()`.
- **Escenario A:** centro con 14 personas cierra su evaluación (solo Guía I) en enero de 2027. En marzo contrata y llega a
  20. La norma ya le pide identificar factores de riesgo (num. 2 b, 7.1 a: Guía II). La inspección muestra:
  «7.1 y 7.9 · Evaluación de los factores de riesgo, vigente · Cerrada el…: contestaron 14 de 14» en verde hasta enero de
  2029; «8.3 a 8.5 · Tus resultados no piden un programa» (`CompanyProgramStandings::forEvaluations` no devuelve nada sin programa, y nunca hubo Guía II); y las filas
  7.8 y 7.7 pasan a «Falta» apuntando a un informe que no existe (`ReportBuilder::guideOf` devuelve null sin Guía II/III).
- **Escenario B:** centro de 48 cierra con Guía II; crece a 55. Num. 2 c y 7.1 b piden además evaluar el entorno
  organizacional (Guía III). La ruta sigue «al día hasta…» dos años.
- **Impacto:** el tablero y la hoja de inspección afirman cumplimiento del 7.1 que la empresa no tiene; el primer cliente
  que crezca (o que cargue la plantilla incompleta, lance, y luego la complete) lo presenta así ante la STPS. C-03 fija el
  conteo al lanzar para no cambiar guías a media campaña; no dice que la vigencia sobreviva a un cambio de tramo.
- **Arreglo (una línea):** en `Nom035Route::facts` comparar las guías de la última evaluación (`$evaluated->instruments`)
  con `guides->instruments(plantilla de hoy)`; si falta la que hoy toca, la etapa 2 queda en ámbar «tu centro creció: hoy le
  toca la Guía II/III» y el programa no dice «no piden».

### N35-2 (Alto) La fila 5.5 ignora a quien requiere valoración fuera de la última evaluación cerrada · CONFIRMADO

- **Dónde:** `app/Modules/Tenancy/Support/Nom035Route.php:79` (`toChannel` = `$toChannel[$evaluated->id]`, solo la última
  cerrada); `Nom035Rows::channeling()` (estado `done` con `toChannel === 0`); `RoutePage.php:99` (imprime «Nadie espera
  valoración clínica»); `CompanyCampaignRecords::current()` (una campaña cerrada sale de la lista a los 30 días).
- **Escenario:** evaluación cerrada en enero, todos canalizados. En marzo hay un asalto; RH lanza la campaña de solo Guía I
  (C-05) y 2 personas salen con «requiere valoración clínica». Nadie registra su canalización. La fila «5.5 y 5.8 c · Quien
  lo requiere según la Guía I, canalizado» sigue en verde y la hoja impresa dice «Nadie espera valoración clínica». El aviso
  en «urgencias» existe mientras la campaña esté en `current()`; 30 días después de cerrarla desaparece también. Lo mismo
  pasa con pendientes de una evaluación anterior cuando se cierra una nueva, y con la evaluación abierta (la fila mira la
  última cerrada).
- **Impacto:** el 5.5 es la obligación más sensible de la norma (personas con trauma); la hoja de inspección afirma algo
  falso. La lista de canalización de cada campaña sigue accesible desde Evaluaciones; lo que se pierde es el aviso en la
  ruta (no revisé el tablero ni los pendientes de Humi).
- **Arreglo:** que `facts->toChannel` sume todas las campañas del centro con Guía I (cualquier tipo y fecha) con personas
  activas sin registro, no solo `$evaluated`.

### N35-3 (Medio) El informe 7.7 afirma una población invitada que ya no es cierta · CONFIRMADO

- **Dónde:** `app/Modules/Results/Support/ReportBuilder.php`, `method()`: usa `$campaign->workers` (congelado al lanzar,
  `LaunchCampaign`) mientras `InviteMissing` agrega altas y las bajas se cancelan sin tocar `workers`.
- **Escenario:** se lanza con 20; entran 3 personas y RH las invita; contestan 22. El inciso d) dice «Se invitó a las 20
  personas del centro; contestaron 22». Con 5 bajas: «Se invitó a las 20…» cuando quedaron 15 invitadas. El mismo informe
  trae `participation.invited` correcto (del conteo real), así que el documento se contradice.
- **Arreglo:** en `method()` usar `invited[$guide]` para «se invitó a», y dejar `workers` como «personas del centro al lanzar».

### N35-4, N35-5 (Bajo): ver resumen.

### Lo que revisé de NOM-035 y está bien

- Guía II: reactivos con «Siempre = 0» (18 a 33), las 20 dimensiones, 8 dominios y 4 categorías con sus ítems, y todos los
  puntos de corte (final 20/45/70/90; categorías y dominios) coinciden con las Tablas 2 y 3 y II.3 c (comparado renglón por renglón contra
  `docs/normas/nom-035/texto-de-referencia.md:145-196`).
- Guía III: los 35 reactivos invertidos, las 25 dimensiones, 10 dominios, 5 categorías y todos los cortes (final
  50/75/99/140) coinciden con las Tablas 5 y 6 y III.3 c (`texto-de-referencia.md:324-385`). Ítems 29 y 54 directos, 30 y 53 invertidos, como en la norma.
- `RiskLevel::fromCutoffs`: el límite inferior pertenece al nivel (C-13); 20, 45, 70, 90 clasifican bien.
- Preguntas filtro: con «No» el bloque no se pide y vale 0; con «Sí» se exige completo (`AnswerValidator`); nunca se aceptan
  ítems de más.
- Guía I: termina con Sección I toda en «No»; valoración con ≥1 en II (7-8), ≥3 en III (9-15) o ≥2 en IV (16-20), como lo cita C-06 (no abrí el GR.I
  del texto de referencia). Se valida antes de tamizar.
- Guías por tamaño: 15/16 y 50/51 exactos (`Nom035GuideRule`); la excepción de demo solo aplica al centro de la sala demo.
- Muestra: fórmula entera con redondeo hacia arriba (51→46, 100→80), reparto por género por resto mayor, sorteo con
  `Random\Randomizer`, y el lanzamiento se niega si la plantilla cambió desde el sorteo. Altas nunca entran a una muestra.
- Conteo de trabajadores: solo activos (`deactivated_at` nulo) del centro, al lanzar, bajo candado.
- Resultados: conteo de cuestionarios por nivel, nunca promedio (C-14); mínimo por grupo congelado al lanzar y aplicado
  tras cada filtro, con supresión complementaria de áreas; solo con la evaluación cerrada.
- Programa: final, categorías y dominios con al menos un cuestionario en Medio o más (C-30).
- Cierre y fechas: el último día termina a medianoche de America/Mexico_City (`CampaignClock::deadline`); la vigencia de 2
  años se compara por instante y se muestra en hora de México.

No revisé: el texto literal de cada reactivo contra `texto-de-referencia.md` (hay tests que lo cubren, no los pude correr),
Interventions (C-30 a C-36 más allá de `needingProgram`), el canal de quejas ni Disclosure.

---


# Anexo A. Vacaciones y permisos (Leave)

## Auditoría del módulo Leave (vacaciones y permisos)

Alcance: `app/Modules/Leave` contra `docs/normas/vacaciones/criterios.md` y la LFT (arts. 74, 76, 78, 79, 80, 81).
Solo lectura. No corrí tests: en el worktree no hay `vendor/`. Las fechas de festivos las verifiqué recalculándolas aparte.

### Crítico

Ninguno.

### Alto

#### A-1. Si se corrige el año de ingreso o de antigüedad, se otorga dos veces el mismo aniversario (o se pierde un periodo)

- **Archivo:** `app/Modules/Leave/Actions/GrantEntitlements.php:130-139` (y `:102-106` en `grantFor`), `app/Modules/Leave/Actions/GrantEntitlement.php:42`. La única llave es `leave_entitlements_one_per_year_of_service` (`tenant_id, employee_id, years_of_service`).
- **Escenario:** la empresa empieza a usar Vacaciones el 2025-01-01. Ana tiene `hired_on` 2020-06-01. El 2025-06-01 se le otorga el año 5 (20 días). En 2026, RH corrige la fecha de ingreso a 2019-06-01 (`EmployeeRequest` permite editar `hired_on` y `seniority_on`). En la siguiente corrida de las 00:30, `PeriodWindow::anniversaries(2019-06-01, 2025-01-01, hoy)` devuelve el 2025-06-01 como **año 6**. Como `had[6]` no existe, se otorga otro periodo con el mismo aniversario (22 días). El 2026-06-01 llega el año 7 (22 días). Termina con 20 + 22 + 22 = 64 días por dos aniversarios; lo correcto son 22 + 22 = 44, así que le sobran 20 días.
- **Al revés (ingreso corregido a 2021):** el 2025-06-01 se vuelve el año 4 y se otorga de nuevo (18 días). Como el año 5 ya existe, el 2026-06-01 no da nada. Los días del 2026 se adelantan un año y quedan con la ventana de disfrute y la prescripción equivocadas (C-09, C-11).
- **Reingreso con fecha nueva:** a quien regresa y RH le pone el nuevo `hired_on`, su nuevo año 1 choca con el año 1 de la relación anterior. Ese año no se otorga y pierde 12 días.
- El test `does not grant a second period of the same year when the hire date is corrected afterwards` solo cubre cuando se corrigen los días (2024-03-15 → 2024-03-10), no el año.
- **Impacto:** saldos inflados o desfasados, constancias art. 81 duplicadas y un finiquito (pendientes) mal calculado. Pega justo en el alta de un cliente nuevo, que es cuando se corrigen fechas mal capturadas.
- **Arreglo sugerido:** no otorgar si ya existe un periodo con ese `anniversary_on`. Cuando cambie la fecha de inicio con periodos ya otorgados, que RH lo concilie a mano: bloquearlo o marcarlo para revisión, no recalcularlo solo.
- **CONFIRMADO** (trazado de punta a punta).

### Medio

#### M-1. Los días adelantados nunca se descuentan al aprobar la siguiente solicitud

- **Archivo:** `app/Modules/Leave/Actions/DecideRequest.php:96-101` (`charge`) y `app/Modules/Leave/Support/Approval.php:20-25`. La asignación solo mira `Balances::of`, que son los periodos, e ignora `Balances::advanced`.
- **Escenario:** política con `allows_advance`. Juan ingresó el 2026-01-10. En julio de 2026 se le aprueban 5 días adelantados: un asiento de −5 sin periodo. El 2027-01-10 recibe su periodo de 12. Su saldo real es 7, y así lo muestran el panel y el portal. Pide 12 días: `Approval::assess` ve 12 en el periodo, da la solicitud por cubierta y la aprueba **sin pasar por el candado de `allowsAdvance`, sin `leave.advance_authorized` en la bitácora y sin `authorized_by`**. Queda en −5 otra vez. Si mientras tanto la política dejó de permitir adelantos, o Juan se cambió a la política «Ley», igual se aprueba. El adelanto nunca se «paga» con el periodo nuevo.
- **Impacto:** se rompe C-17 (todo día adelantado necesita que la política lo permita y queda registrado quién lo autorizó). La empresa puede conceder más días de los generados sin quedar registrado. Además, la pantalla de aprobación dice que cabe cuando el saldo neto no alcanza.
- **Arreglo sugerido:** en `Approval::assess`, descontar el adelanto pendiente del total disponible y tratar la diferencia como `shortBy`. También se puede compensar el adelanto contra el periodo nuevo con un asiento al otorgarlo.
- **CONFIRMADO.**

#### M-2. Al reactivar a alguien se le otorgan los aniversarios del tiempo en que no trabajó

- **Archivo:** `app/Modules/Leave/Listeners/GrantOnHire.php:28` → `GrantEntitlements::grantFor` (`:102-106`).
- **Escenario:** María ingresó el 2024-02-01 y salió el 2026-06-30 (finiquito liquidado). Se reactiva el 2027-09-01 sin cambiar `hired_on`. `grantFor` le otorga de inmediato el año 3 con aniversario 2027-02-01 (16 días), aunque ese «año de servicios» no lo trabajó (art. 76).
- **Impacto:** días otorgados sin derecho cuando la reactivación es un reingreso y no la corrección de una baja por error. El sistema no distingue un caso del otro. Si RH corrige la fecha para evitarlo, cae en A-1.
- **Arreglo sugerido:** cuando ya hay un finiquito liquidado, no otorgar aniversarios entre la baja y el reingreso sin que RH lo confirme (o pedir la fecha de antigüedad reconocida al reactivar).
- **PLAUSIBLE.** Depende de si la empresa reconoce la antigüedad anterior; el código no lo pregunta.

### Bajo

#### B-1. Si se agregó un festivo después de crear la solicitud, el recorte por baja devuelve días de más

- **Archivo:** `app/Modules/Leave/Actions/TrimRequestsAfter.php:61-62`. `kept` se calcula con los festivos y la semana laboral de **hoy**; `working_days` se calculó al crear la solicitud.
- **Escenario:** solicitud del lunes 2026-12-07 al viernes 2026-12-18, de 10 días hábiles. Después la empresa agrega el 2026-12-08 como festivo. Baja efectiva el 2026-12-11: `kept` = 4 (días 7, 9, 10 y 11) y `returned` = 10 − 4 = 6. Con el conteo con el que se cargó la solicitud, debieron conservarse 5 días y devolverse 5. Sale un día de más en los pendientes del finiquito. Pasa lo mismo si la política cambió de L–V a L–S.
- **Impacto:** el finiquito sale con 1 o 2 días de más. C-04 dice que un festivo agregado después no cambia una solicitud ya creada.
- **Arreglo sugerido:** calcular `returned` como el conteo de `(efectiva+1 … ends_on)` y no como `working_days − kept`, o congelar los festivos de la solicitud.
- **CONFIRMADO.**

#### B-2. El proporcional no cuenta el día de la baja (el código sigue el criterio; quizá el criterio contradiga la LFT)

- **Archivo:** `app/Modules/Leave/Support/ProportionalDays.php:22` (`diffInDays`), que sigue a C-07: «del 15 de marzo al 14 de julio son 121 días».
- **Escenario:** el último aniversario fue el 2026-03-15, el año en curso da 22 días y la baja es el 2026-07-14. La persona trabajó del 15 de marzo al 14 de julio, que son 122 días, pero se cuentan 121: 22 × 121 / 365 = 7.29 en lugar de 7.35.
- **Impacto:** unas centésimas de día en contra de la persona en cada finiquito. El art. 79 habla de una remuneración «proporcionada al tiempo de servicios prestados», y el día de la baja normalmente sí se trabaja.
- **Arreglo sugerido:** que el dueño decida en el criterio si cuenta ambos extremos (`+1`). Si lo cambia, se cambian el criterio y el test.
- **PLAUSIBLE** (es una interpretación; el código cumple el criterio tal como está escrito).

### Lo que revisé y está bien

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

# Anexo B. Asistencia y jornada (Attendance)

## Auditoría: módulo Attendance contra `docs/normas/jornada/criterios.md`

Solo lectura, rama `claude/fable-project-audit-7b67af` (main en 4bd93da61). No se corrieron tests: todo se trazó en el código.
Rutas relativas a `app/Modules/Attendance/` salvo que se diga otra cosa.

### Crítico

Ninguno.

### Alto

#### A1. Un turno nocturno que entra después de medianoche se cuenta en el día siguiente: un día queda vacío y el otro con doble turno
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

#### A2. Olvidar la salida obliga a registrar una jornada de 24 h al día siguiente
- **Dónde:** `Enums/MarkType.php:22-28`, `Actions/RecordMark.php:72-87`, `Support/PunchDay.php:28-40`.
- **Escenario:** el lunes la persona marca entrada a las 08:00 y olvida la salida. El martes a las 08:00 no puede marcar entrada: `allowedAfter(Start)` solo permite pausa o salida, y la entrada se rechaza con `day_already_open`. Su único camino en Marcar es pulsar «Salida» y después «Entrada».
  - Así queda un lunes de **08:00 a 08:00 del martes: 1 440 min trabajados**.
  - Contra 480 programados son 960 min de extra (en 2026: 540 dobles y 420 triples). Se encienden los avisos de más de 12 h, más de 4 h extra en el día, tope semanal rebasado y más de 4 h triples.
  - El día tiene salida, así que `ConfirmWeek::blocker` no lo detiene y la semana se puede **confirmar** así.
  - La alternativa es no marcar y pedir una corrección. Mientras RH no la aprueba, la llegada del martes no queda registrada. Agregar la salida del lunes después de que ya existe la salida del martes se rechaza con `sequence_invalid` (`CorrectedSequence`). RH tiene que **mover** la salida del martes al lunes, cosa que no es obvia.
- **Impacto:** cada salida olvidada, algo de todos los días en una plantilla real, produce un día de 24 h con 16 h extra en el registro y en el CSV para la STPS, y RH tiene que limpiarlo a mano. Si se confirma, la empresa queda con prueba plena de 16 h extra que no se trabajaron.
- **Arreglo:** cuando la entrada abierta tiene más de X h (por ejemplo 16), permitir una entrada nueva, dejar el día anterior como «Sin marca de fin» y abrir de una vez la solicitud de corrección.
- **CONFIRMADO.**

#### A3. El criterio 2.9 contradice el art. 61: los turnos nocturno y mixto no generan extra por pasar de 7 h o 7 h 30
- **Dónde:** `Support/HoursCalculator.php:24-48` (`$shift` no se usa), `Support/LegalLimits.php:30-35` (48 h a la semana para todos los turnos), `Support/ScheduleInput.php:33` (hasta 720 min ordinarios por día).
- **Escenario:** una persona de turno nocturno programada 6 × 8 h (48 h) en 2026 trabaja exactamente eso. El código no le cuenta horas extra. El art. 61 del decreto fija «siete [horas] la nocturna», así que la lectura estricta da 1 h extra por día, **6 h a la semana pagadas al doble**. Que el máximo semanal nocturno sea de 42 h (6 × 7) es una inferencia, no texto de la ley. La distribución por acuerdo del art. 58 (2.6) no se cuestiona aquí: el punto es solo el tope diario por tipo de turno.
- **Impacto:** a la empresa no le aparece la deuda de horas extra de su turno nocturno o mixto, y el reporte para la autoridad dice «0 extra» donde la STPS o un tribunal pueden ver extra. El criterio mismo lo marca como «⚠ pendiente del usuario» desde v0.3, pero el código ya se comporta así en producción.
- **Arreglo:** decidirlo antes del primer cliente. Si se adopta la lectura del art. 61: tope diario por `ShiftType` y máximo semanal de 6 × 7 h (nocturna) y 6 × 7.5 h (mixta), topado al del año.
- **CONFIRMADO** en el código (sigue al criterio); el defecto legal del criterio frente a la LFT es **PLAUSIBLE** (depende de la interpretación, igual que M5).

### Medio

#### M1. La prima dominical (criterio 2.5, art. 71) no se calcula ni se señala
- **Dónde:** `Support/HoursCalculator.php`, `Actions/BuildAuthorityReport.php`, `Support/AuthorityCsv.php:20-27`. En el módulo no hay ninguna referencia a domingo ni a prima.
- **Escenario:** una persona con descanso el lunes trabaja el domingo 8 h. El reporte y el CSV dicen «Ordinarias 480». No hay columna, aviso ni conteo de domingos trabajados.
- **Impacto:** el criterio 2.5 está en la sección «Qué calcula Humetría», pero el código no lo hace. RH no tiene el dato para pagar el 25 % adicional y el reporte no lo muestra.
- **Arreglo:** agregar «Domingo trabajado» por día (aviso más columna en el CSV), o mover 2.5 a «fuera de alcance» con su razón.
- **CONFIRMADO.**

#### M2. Trabajar en día festivo (arts. 74 y 75) se cuenta como jornada ordinaria y el criterio no lo trata
- **Dónde:** `Support/HoursCalculator.php:36-54`, `Support/WorkedDay.php:35-39`. Los festivos solo se usan en `WeekCompleteness.php:52` para no exigir marca.
- **Escenario:** el 1 de enero, programado 8 h, la persona trabaja 8 h. Salen «Ordinarias 480», sin aviso y sin separarlo, igual que un día normal. El art. 75 obliga a pagarlo doble además del salario.
- **Impacto:** RH no se entera de quién trabajó un festivo, y el reporte lo presenta como jornada ordinaria. El criterio 2.9 separa el día de descanso (art. 73) pero no menciona el festivo: es un hueco del criterio frente a la LFT.
- **Arreglo:** agregar al criterio «festivo trabajado» como el día de descanso: minutos aparte más un aviso en el día.
- **CONFIRMADO** (hueco del criterio y del código).

#### M3. Se acepta un horario sin día de descanso (art. 69), y quien no tiene horario se calcula con 7 días laborables
- **Dónde:** `Support/ScheduleInput.php:32-33` (los siete días pueden ser > 0), `resources/js/components/attendance/schedule-warnings.tsx:27-30` (sin aviso de descanso), `Support/WorkedDay.php:35-36` (sin horario: 480 min cada día y ningún descanso).
- **Escenario:** RH guarda 7 × 6 h (42 h). El formulario no avisa nada. Si la persona trabaja los 7 días, ninguno es descanso, así que el domingo no va a «Día de descanso» (art. 73) y nada señala que se violó el art. 69. Lo mismo con «Sin horario»: 7 días de 8 h dan 48 h ordinarias y 8 h extra, y nunca «descanso trabajado».
- **Impacto:** el sistema acepta y documenta un horario ilegal, y el trabajo del 7.º día se paga como extra (o como ordinario) y no con el doble del art. 73.
- **Arreglo:** exigir, o por lo menos avisar en el formulario y en el reporte, al menos un día con 0 min por cada 6 trabajados.
- **CONFIRMADO.**

#### M4. Una corrección pedida sobre una marca tomada en otro huso horario se guarda corrida por la diferencia de zona
- **Dónde:** `Http/Controllers/CorrectionRequestController.php:50-51` (`proposedAt($timezone)` con la zona del **centro de la persona**), mientras el formulario muestra la hora en la zona de la marca (`Support/PersonWeek.php:145,151`; `correction-form.tsx:29` arranca con `ask.time`). RH la ve en dos zonas distintas (`Support/CorrectionPages.php:125` y `:127`).
- **Escenario:** una persona de un centro en CDMX (UTC−6) viaja a un centro en Tijuana (UTC−8 en noviembre). Marca entrada a las 08:00 de Tijuana y su semana dice «08:00 · hora de Tijuana». Pide corregirla a 07:50. El servidor lee 07:50 de CDMX, que son las **05:50 de Tijuana**. RH ve «antes 08:00, pide 07:50», cree que son 10 minutos y aprueba. Quedan 2 h 10 trabajadas de más. `CorrectMarkDirectly` sí usa `$original->timezone`. La solicitud de la persona no.
- **Impacto:** horas y extra infladas o recortadas por 1 a 3 h en empresas con centros en Tijuana, Hermosillo, Chihuahua o Cancún. Además RH aprueba sin ver el cambio real.
- **Arreglo:** interpretar `proposed_at` en la zona de la marca original (o en la del día) y mostrar las dos horas en esa misma zona.
- **CONFIRMADO.**

#### M5. Una semana que cruza el año usa los límites del año de su lunes
- **Dónde:** `Support/PersonWeek.php:83`, `Support/TeamWeek.php:54`, `Actions/BuildAuthorityReport.php:207,209` (`CarbonImmutable::parse($monday)->year`).
- **Escenario:** la semana del lunes 28 de diciembre de 2026 al domingo 3 de enero de 2027. Si la persona trabaja 6 × 8 h, de lunes 28 a sábado 2, el código usa 48 h y no hay extra. El transitorio segundo dice «a partir del 1 de enero del año que corresponda» las 46 h de 2027, y con 46 serían 2 h extra. Esto se repite cada fin de año hasta 2030 (46→44→42→40).
- **Impacto:** la primera semana del registro obligatorio (1 de enero de 2027) sale con el límite viejo, y el criterio 2.1 no dice qué año manda en una semana partida. La lectura más favorable a la persona trabajadora (art. 18) sería el límite menor.
- **Arreglo:** escribir la regla en 2.1 (por ejemplo, el año del domingo o el límite menor) y aplicarla en los tres llamados.
- **CONFIRMADO** en el código; el defecto legal es **PLAUSIBLE** (depende de la interpretación).

#### M6. RH no puede agregar una marca que falta: el último día de quien se dio de baja queda abierto y en 0 h para siempre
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

### Bajo

#### B1. Anular una marca (corrección sin hora) no revisa la secuencia
- **Dónde:** `Actions/CorrectMarkDirectly.php:60` (`CorrectedSequence::follows` solo corre cuando `$at !== null`). `ConfirmWeek::blocker` (`Actions/ConfirmWeek.php:110-116`) solo mira la **última** marca de la semana.
- **Escenario:** RH anula la salida del lunes 17:00 cuando ya existe la entrada del martes. El lunes queda con entrada y sin salida, 0 min, y «Sin marca de fin». En una empresa sin Vacaciones y permisos (donde no se calcula `uncovered`), la semana se puede confirmar con un día de 0 h que sí se trabajó. Si se anula la última salida, la persona queda con el día abierto y solo puede marcar «Salida».
- **Impacto:** el registro queda incoherente sin aviso al anular. Requiere una acción de RH, por eso es Bajo.
- **Arreglo:** pasar la anulación por `CorrectedSequence` (o pedir confirmación cuando deja un día sin cierre) y bloquear `day_open` en cualquier día de la semana, no solo en el último.
- **CONFIRMADO.**

#### B2. En el reporte, un turno de noche en curso aparece como «Sin marca de fin» después de medianoche
- **Dónde:** `Actions/BuildAuthorityReport.php:520-521` («En curso» solo si la fecha del día es **hoy**). «Mi semana» sí da por abierto el día de ayer (`Support/PersonWeek.php:46,66`).
- **Escenario:** la persona entra el lunes a las 22:00. RH abre el reporte el martes a las 02:00: el día del lunes sale con «Sin marca de fin», suma en `withoutEndDays` y la persona aparece entre los señalados (`ReportPages.php:121-128`), aunque sigue trabajando.
- **Impacto:** falsos avisos en el reporte para quien trabaja de noche.
- **Arreglo:** usar la misma regla que `PersonWeek`: un día de hoy o de ayer cuya última marca es la última de la persona está en curso.
- **CONFIRMADO.**

#### B3. El panel de Asistencia no cuenta las horas trabajadas en día de descanso
- **Dónde:** `Support/AttendancePages.php:111-112,124-126` (solo pasa `ordinaryMinutes` y `overtimeMinutes`), `resources/js/components/attendance/week-panel.tsx:53` («trabajadas» = ordinarias + extra), `person-week-row.tsx:34` (`hoursSplit`).
- **Escenario:** una persona trabaja 8 h solo en su día de descanso. En el panel de la semana aparece «Sin horas», y el total del equipo tiene 8 h menos.
- **Impacto:** RH no ve justo las horas que el art. 73 manda pagar doble. El reporte y «Mi semana» sí las muestran, por eso es Bajo.
- **Arreglo:** pasar `restDayMinutes` y sumarlo al total con su propia etiqueta.
- **CONFIRMADO.**

### Lo que revisé y está bien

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

# Anexo C. NOM-037 y Ley Silla

## Auditoría normativa: NOM-037 (Teletrabajo) y Ley Silla (Seating)

Solo lectura, 2026-11-30, rama `claude/fable-project-audit-7b67af` (main en 4bd93da61). Criterio de CONFIRMADO: lo seguí en
el código de punta a punta, hasta el estado de la fila o el texto que ve el cliente. No se escribieron ni corrieron tests.
Se ordena poniendo primero un «Cumple» falso y después un «Falta» falso.

---

### Alto

#### A1. Ley Silla: los puestos industriales con «la naturaleza no permite el asiento» nunca se evalúan, y R2 sale «Cumple»
- **Dónde:** `app/Modules/Seating/Actions/StartAssessment.php:44` (se niega: «no se evalúa»), `app/Modules/Seating/Support/ComplianceRows.php:45` (`$eligible` deja fuera `nature_allows === false`), y lo mismo en `SeatingAlerts.php:52` y `PlanPages.php:73`.
- **Escenario:** una planta industrial registra «Línea de ensamble» con `nature_allows=false` y una razón, y asigna a 40 personas que trabajan de pie. No se puede abrir ninguna evaluación. R2 «Evaluación vigente de cada persona que trabaja de pie» no cuenta a esas 40 personas y sale **Cumple**. R7, R8 y R9 no tienen nada que revisar.
- **Contra la fuente:** las Disposiciones, Segunda, aplican a «todos los centros de trabajo […] que cuenten con personas trabajadoras que realicen tareas […] en bipedestación». La Quinta D manda «determinar el nivel de riesgo de cada persona trabajadora que labora en bipedestación». El criterio C-03 dice que la razón de RH la ve la Comisión «al evaluar» y que puede objetarla en el acta, así que la evaluación sí se hace. La excepción del 132 V («cuando lo permita la naturaleza del trabajo») es sobre **dar el asiento**, no sobre evaluar el riesgo.
- **Impacto:** el expediente presenta como cumplida la evaluación individual de un centro industrial que no evaluó a nadie. Es la obligación central que verifica la STPS, y la multa se calcula por persona afectada.
- **Arreglo:** permitir y exigir la evaluación también en estos puestos; la excepción solo quita R4, R5 y R11 (asiento y pausas). Además, al cambiar el sector de Industrial a otro, limpiar `nature_allows` (hoy solo cambia cuando se vuelve a guardar el puesto).
- **CONFIRMADO**

#### A2. NOM-037 5.7: «Equipo proporcionado» sale «Cumple» cuando RH escribe por qué no entregó nada
- **Dónde:** `app/Modules/Telework/Support/ComplianceRows.php:358` (`no_equipment_reason` cuenta como «covered») y la línea 641 (Done). El campo lo llena RH en `JoinRoster` (`roster-fields.tsx:65`: «Si no se le entregó ninguno, escribe por qué»).
- **Escenario:** RH da de alta a 10 personas sin entregarles silla ni equipo y escribe «Usa su propio equipo». La fila 5.7 sale **Cumple**, «10 de 10 personas con equipo confirmado o con la justificación de no recibirlo».
- **Contra la fuente:** la negativa válida es la que **firma la persona** con su motivo, por artículo (C-22, 10.3 obs. a 5.7). Eso ya existe como `EquipmentStatus::Refused`. Que el patrón no entregue es incumplimiento aunque lo justifique: «deberá justificar ante la autoridad del trabajo los motivos, pero estaría en incumplimiento» [RC, promovente 58], citado en C-22. Además, 5.7 a) obliga a dar la silla.
- **Impacto:** el expediente afirma que se cumple 5.7 con un texto que la propia STPS considera incumplimiento.
- **Arreglo:** que `no_equipment_reason` deje la fila en Partial o Missing, con la justificación como detalle; solo `Received` o `Refused` firmados por la persona cuentan como cubiertos.
- **CONFIRMADO**

#### A3. NOM-037: el alta en el padrón siempre es «hoy», y las capacitaciones previas no cuentan
- **Dónde:** `app/Modules/Telework/Actions/JoinRoster.php:52` (`started_at => now()`, el único lugar que lo escribe) y `app/Modules/Telework/Support/TrainingDue.php:96` (`training.held_on >= started_at`).
- **Escenario:** el primer cliente tiene 30 personas que teletrabajan desde 2024. Las carga hoy y registra la capacitación que dio en marzo de 2026 (`held_on=2026-03-10`, que se acepta porque no es futura). El padrón de 5.1 dice «Desde 30/11/2026» para todas. `TrainingDue` ignora la capacitación de marzo, la fila 5.9 sale **Falta**, «Ninguna de las 30 personas tiene una capacitación registrada», y su vencimiento se corre a nov-2027. Lo mismo le pasa a quien se capacitó como aspirante un día antes de entrar al padrón.
- **Impacto:** no se puede cargar la historia real. El listado 5.1 (C-05) muestra fechas de alta falsas y 5.9 contradice la evidencia que el cliente sí tiene. El vencimiento anual sale mal en los dos sentidos.
- **Arreglo:** pedir la fecha de alta real en `JoinRoster` (no futura) y contar toda capacitación del centro en los 12 meses anteriores, no solo las del periodo. Si se quiere esa regla, escribirla en C-24, que hoy no la menciona.
- **CONFIRMADO**

---

### Medio

#### M1. NOM-037 5.1: al listado del expediente le faltan género, actividades y perfil de puesto, y la fila dice «Cumple»
- **Dónde:** `app/Modules/Telework/Support/Dossier.php:112-135` (`roster()` solo da nombre, puesto, %, desde y, si se puede, estado civil, teléfono y domicilio), `resources/js/components/telework/dossier-roster.tsx`. La fila 5.1 sale Done con solo tener a una persona activa (`ComplianceRows.php:475`).
- **Escenario:** el inspector pide el listado 5.1 y el expediente impreso no trae b) género, d) actividades ni e) perfil de puesto (solo el título). Esos datos se capturan (`activities`, `job_profile`, el género del roster), pero no salen en el expediente.
- **Impacto:** el documento que se presenta no tiene 3 de los 11 datos del 5.1, aunque C-04 promete «el padrón tiene los 11 datos».
- **Arreglo:** agregar género, actividades y perfil de puesto a `Dossier::roster()` y a su tabla.
- **CONFIRMADO**

#### M2. NOM-037, política escrita con preguntas: el inciso h) (lactancia) contradice 5.2 h) y queda «cubierto»
- **Dónde:** `app/Modules/Telework/Support/Writing/PolicyTemplate.php:61-63` y `:87` (el propio `TODO-LEGAL` lo reconoce), y la sección `h` de la línea 93.
- **Escenario:** RH escoge «Dos descansos de 30 minutos». La política publicada dice «Las personas en periodo de lactancia tienen dos descansos de 30 minutos». Con eso es la empresa la que fija la modalidad, cuando 5.2 h) y el art. 170 LFT dicen «pudiendo elegir» la trabajadora. Tampoco dice «durante un máximo de seis meses» ni «determine el horario», y aun así el inciso h) se marca como cubierto.
- **Impacto:** se presenta ante la STPS una política que le quita un derecho a la trabajadora y declara cubierto un inciso que no cumple. Hay 12 marcas `TODO-LEGAL` en `Telework/Support/Writing/`, y C-19 exige que un abogado las valide **antes de producción**. El cliente llega con esos textos sin validar.
- **Arreglo:** que el texto de h) diga que ella elige entre las dos formas, por un máximo de seis meses, y en qué horario. Bloquear «Escribir con preguntas» hasta que el abogado firme los `TODO-LEGAL`. También revisar que la sección `e` fija «de lunes a viernes» para cualquier empresa.
- **CONFIRMADO**

#### M3. Ley Silla R4: un puesto con resultado B o C con un área de descanso compartida sale «Falta asiento»
- **Dónde:** `app/Modules/Seating/Support/ComplianceRows.php:109-117` y `usableSeats()` (`:223-234`): solo cuentan los asientos que tienen el `position_id` del puesto. Un asiento de área de descanso puede no tener puesto (`SeatRequest` y `SaveSeat` lo permiten, y R5 y R6 lo tratan como si sirviera a todos).
- **Escenario:** un puesto con Figura 1 = C (asiento «en un lugar determinado dentro del centro») y un comedor con 10 sillas registrado sin puesto. R5 sale Cumple, pero R4 «Asientos en cada puesto» sale **Falta**, 1. El test de R5 (`ComplianceRowsTest.php:191-203`) arma justo este caso y nunca revisa R4.
- **Impacto:** un «Falta» falso en el expediente, y RH termina inventando asientos por puesto para que se ponga en verde.
- **Arreglo:** en los puestos B o C, que R4 cuente también los asientos de descanso sin puesto, o que R4 se limite a los puestos con resultado A.
- **CONFIRMADO**

#### M4. Ley Silla R9: una canalización vieja cubre para siempre los malestares nuevos
- **Dónde:** `app/Modules/Seating/Support/ComplianceRows.php:170-175` y `ComplianceFacts.php:72,91`. `MedicalReferral` no tiene `assessment_id` ni se compara con la fecha de la evaluación: basta que la persona tenga cualquier canalización alguna vez.
- **Escenario:** a la persona se le evaluó en 2025 con f=3 y se le canalizó. En 2026 se le reevalúa y vuelve a salir con f=3. R9 «Quien tiene malestares, canalizado» sale **Cumple** sin una canalización nueva.
- **Impacto:** un «Cumple» falso en la Quinta J.
- **Arreglo:** contar solo la canalización con `referred_on >= signed_at` de la evaluación vigente, o ligarla a la evaluación.
- **CONFIRMADO.** Aparte, solo f=3 dispara la canalización. La opción 2 («dolor y/o pesadez ocasional en piernas y/o espalda») también son «signos o síntomas» (Quinta J), y C-11 no fija el umbral: **PLAUSIBLE**; documentar el umbral en C-11 o incluir f=2.

#### M5. Ley Silla: cambiar el piso o las pausas del puesto no marca la reevaluación (C-07)
- **Dónde:** `app/Modules/Seating/Actions/SavePosition.php` no toca las evaluaciones. `FlagReassessment::changed()` (`FlagReassessment.php:35-45`) solo reacciona al cambio de puesto, de calzado y de malestar.
- **Escenario:** RH pone tapete antifatiga (`default_surface` de 3 a 1) o quita las pausas programadas (`default_pauses` de 1 a 3). Las evaluaciones firmadas siguen «vigentes» con el puntaje viejo hasta 12 meses. R2 sale Cumple, y el registro de la Quinta C describe condiciones que ya no existen.
- **Contra el criterio:** C-07 dice reevaluar «antes si cambia el puesto, el calzado, el piso, las pausas o se reporta un malestar».
- **Arreglo:** cuando cambie una condicionante del puesto (a, b, c, e o g), marcar `reassessment_due` en las evaluaciones firmadas de ese puesto.
- **CONFIRMADO**

---

### Bajo

#### B1. Ley Silla: el plazo de reevaluación no lo puede cambiar RH
- `config/seating.php` (`reassessment_months=12`) es de toda la plataforma. C-07: «RH puede cambiar el plazo». No hay un ajuste por empresa (comparar con `TeleworkSettings`). **CONFIRMADO.** Arreglo: un ajuste por empresa, como el periodo de NOM-037.

#### B2. Ley Silla R2 «Cumple» con puestos registrados pero sin personas asignadas
- `ComplianceRows.php:85-90`: con puestos y sin asignaciones, no hay a quién evaluar ni nada vencido, y la fila sale Met («Sin pendientes»). Solo R1 lo advierte. Escenario: un centro con 3 puestos de pie y ninguna persona asignada sale «Cumple» en la evaluación individual sin una sola evaluación. **CONFIRMADO.** Arreglo: con puestos elegibles y cero asignaciones, que R2 quede Pending o Missing.

#### B3. Ley Silla: un centro que declaró «sin puestos de pie» sale con «Falta» en R10, R12 y R13
- `ComplianceRows.php:61-62,177-186`: R10, R12 y R13 no miran `no_standing_positions`. `RouteStages` sí marca el centro como «No aplica», pero `CenterBoard` y el `Dossier` imprimen «Falta» en el reglamento, el diagnóstico y la Comisión. C-03: «No se le exige más». Además, para R2 y R4 en «No aplica», `DossierLines::of` usa el texto de R5 y R11 («ningún puesto con resultado B o C»). **CONFIRMADO.** Arreglo: que esas filas sean NotApplicable si el centro declaró nadie de pie, con un texto propio para cada fila.

#### B4. Ley Silla R10: un reglamento firmado pero no depositado sale «Advertencia», no «Falta»
- `ComplianceRows.php:177-186`: con Signed, `row('r10', 0, 1)` da Warning. LFT 424 IV y C-13: el reglamento «surte efectos desde el depósito», así que antes de depositarlo no existe. Además, ya depositado no hay forma de hacer una versión nueva (`DraftRegulation.php`: «ya está firmado y no se edita»). **CONFIRMADO.** Arreglo: Missing hasta el depósito, y versiones para revisarlo.

#### B5. Ley Silla R7: lo cumple una medida «Planeada» sin fecha ni responsable
- `ComplianceRows.php:140-157` cuenta cualquier medida no cancelada del puesto o de la evaluación, aunque sea anterior a ella. C-10 pide «estado, responsable, fecha y evidencia». **CONFIRMADO.** Arreglo: exigir la fecha compromiso y una medida posterior a la evaluación vigente.

#### B6. Ley Silla, conteos del expediente: entran personas dadas de baja y evaluaciones viejas
- `Dossier.php:91-102` (`levels`) y `DossierLines::people` toman la última evaluación firmada de **toda persona que la tuvo alguna vez**. No filtran a quien ya no ocupa un puesto: `EndOnDeactivationOrMove` cierra la asignación, pero la evaluación sigue firmada. R3 cuenta como pendientes de acta también las evaluaciones viejas que ya se reemplazaron. Escenario: 20 personas evaluadas y 5 se van; el expediente sigue diciendo «20 personas con evaluación firmada» con su reparto por nivel. **CONFIRMADO.** Arreglo: usar el mismo `currentOfPeople` que R2.

#### B7. Ley Silla: reemplazar una evidencia o foto borra la anterior
- `SaveMeasure.php` y `SaveSeat.php` (`$this->files->delete($replaced)`): al subir una evidencia o foto nueva, la anterior se borra del disco. C-17: no hay borrado y se conserva el ejercicio en curso y el anterior. **CONFIRMADO.** Arreglo: guardar la historia de las evidencias, sin borrar.

#### B8. NOM-037: los criterios se contradicen sobre qué sección se aplica al nuevo domicilio
- C-14: «La Sección II también se aplica cuando cambia el lugar (6.7)». C-26: el cambio de domicilio da un «Nuevo lugar con su lista Sección I». El código sigue a C-14 para quien ya está activo (`SubmitNotice.php:125`). Sus preguntas están redactadas para un lugar en uso («el lugar que usted utiliza»), no para uno propuesto. **CONFIRMADO** (contradicción de documentos). Arreglo: decidir y corregir uno de los dos criterios.

#### B9. Detalles menores
- C-24 dice avisar con «menos de 30 días»; `TrainingDue::warningOf` avisa un mes antes (28 a 31 días). Es inofensivo, pero no es lo que dice el criterio.
- El encabezado de `docs/normas/nom-037/criterios.md` dice «Versión 1.1» y el historial llega a 1.2.
- `StartAssessment.php:55` usa la última respuesta de salud de la persona aunque sea de hace años (`person_provided_health_data=true` con un dato viejo). La Comisión puede corregirla, pero la marca «sin información de la persona» no aparece.
- Privacidad, para el agente correspondiente: `Telework/Support/Dossier.php:165` manda `note` (las observaciones de la Comisión) aunque su comentario dice «never its notes or plan».

---

### Lo que revisé y está bien

- **Lista NOM-037:** las 109 preguntas del Apéndice 3 son idénticas a `texto-de-referencia.md`, en texto, orden y sección (comparación automática). La respuesta favorable de las 109 coincide con el anexo de los criterios. Revisé a mano las polaridades dudosas (S1-35/S2-28, S1-37/S2-30, S2-33, S2-48/49, S1-46, S2-61) y son coherentes. Las 13 preguntas de Humetría (H1/H2) cubren la tabla de C-08.
- **`AnswerRules`:** «No aplica» e «Informativa» nunca marcan riesgo; la nota se exige solo con la respuesta desfavorable; las preguntas sensibles se pueden dejar sin contestar si la persona no da su consentimiento (C-25).
- **Alcance de más del 40 %:** el `CHECK (telework_percentage > 40 AND <= 100)` de la base y `min:41` en el request. 40 no entra y 41 sí.
- **Vigencia de la validación** (`WorkplaceStanding`): el día se toma en America/Mexico_City, con `addMonthsNoOverflow`; vence a las 00:00 locales; «No validado» bloquea; sin una revisión, el lugar queda «Pendiente».
- **`ReviewWorkplace`:** pide notas con respuestas desfavorables y al no validar, plan y fecha con «validado con plan» (fecha no pasada en hora de México), y una lista contestada para validar por visita o a distancia. Tiene candados contra decisiones dobles.
- **`JoinRoster`:** pide los datos del 5.1 y al menos un lugar validado y vigente; pide el acuse de riesgos a quien llega.
- **`ScheduleReviews`:** pide la Sección II 30 días antes de que venza la validación, una vez por revisión, por empresa, y aísla los fallos de cada una.
- **Acuses NOM-037:** cada versión es un documento con su `id`, así que un acuse viejo no cuenta para la versión nueva. La audiencia de la política son las personas activas del centro (C-20); la de riesgos, el padrón y la Comisión con rol vigente (C-23). Quien se va deja de contar en los dos lados.
- **Capacitación:** no acepta fechas futuras (request y acción); solo asistentes activos del centro; los temas no cubiertos se calculan en una ventana de 12 meses en hora de México.
- **Bajas y cambios de centro:** `EndOnDeactivation` y `EndOnMove` cierran el periodo de NOM-037; `EndOnDeactivationOrMove` cierra la asignación de Ley Silla.
- **Equipo:** la base exige el motivo de la negativa (`equipment_items_refusal_has_reason`).
- **Retención NOM-037:** solo se borran preguntas de una lista en borrador y asignaciones de la Comisión.
- **Calificación de Ley Silla (`Assessment.php`):** los 7 textos de las condicionantes y sus 21 opciones coinciden con el DOF; exige las siete, cada una de 1 a 3; 7 es Bajo, 8 a 14 Medio y 15 a 21 Alto, sin otra regla. `placement()` sigue la Figura 1 (A, B, C), y «prolongada» es `> 180` minutos.
- **Firma de la evaluación:** solo un integrante de la Comisión con rol vigente; exige los datos de la Quinta C; congela un snapshot; impide firmar si la persona ya cambió de puesto.
- **Encuesta de Ley Silla:** el mínimo por grupo se congela al lanzarla (`survey->minGroup`); hay supresión por área y por pregunta; las preguntas SS-nn se rotulan como de Humetría y no suman al riesgo.
- **Reglamento interior:** exige 4 partes antes de firmar; firma, depósito (con folio) y reparto en orden, sin fechas futuras ni anteriores al paso previo.

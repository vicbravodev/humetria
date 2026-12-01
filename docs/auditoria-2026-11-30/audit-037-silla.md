# Auditoría normativa: NOM-037 (Teletrabajo) y Ley Silla (Seating)

Solo lectura, 2026-11-30, rama `claude/fable-project-audit-7b67af` (main en 4bd93da61). Criterio de CONFIRMADO: lo seguí en
el código de punta a punta, hasta el estado de la fila o el texto que ve el cliente. No se escribieron ni corrieron tests.
Se ordena poniendo primero un «Cumple» falso y después un «Falta» falso.

---

## Alto

### A1. Ley Silla: los puestos industriales con «la naturaleza no permite el asiento» nunca se evalúan, y R2 sale «Cumple»
- **Dónde:** `app/Modules/Seating/Actions/StartAssessment.php:44` (se niega: «no se evalúa»), `app/Modules/Seating/Support/ComplianceRows.php:45` (`$eligible` deja fuera `nature_allows === false`), y lo mismo en `SeatingAlerts.php:52` y `PlanPages.php:73`.
- **Escenario:** una planta industrial registra «Línea de ensamble» con `nature_allows=false` y una razón, y asigna a 40 personas que trabajan de pie. No se puede abrir ninguna evaluación. R2 «Evaluación vigente de cada persona que trabaja de pie» no cuenta a esas 40 personas y sale **Cumple**. R7, R8 y R9 no tienen nada que revisar.
- **Contra la fuente:** las Disposiciones, Segunda, aplican a «todos los centros de trabajo […] que cuenten con personas trabajadoras que realicen tareas […] en bipedestación». La Quinta D manda «determinar el nivel de riesgo de cada persona trabajadora que labora en bipedestación». El criterio C-03 dice que la razón de RH la ve la Comisión «al evaluar» y que puede objetarla en el acta, así que la evaluación sí se hace. La excepción del 132 V («cuando lo permita la naturaleza del trabajo») es sobre **dar el asiento**, no sobre evaluar el riesgo.
- **Impacto:** el expediente presenta como cumplida la evaluación individual de un centro industrial que no evaluó a nadie. Es la obligación central que verifica la STPS, y la multa se calcula por persona afectada.
- **Arreglo:** permitir y exigir la evaluación también en estos puestos; la excepción solo quita R4, R5 y R11 (asiento y pausas). Además, al cambiar el sector de Industrial a otro, limpiar `nature_allows` (hoy solo cambia cuando se vuelve a guardar el puesto).
- **CONFIRMADO**

### A2. NOM-037 5.7: «Equipo proporcionado» sale «Cumple» cuando RH escribe por qué no entregó nada
- **Dónde:** `app/Modules/Telework/Support/ComplianceRows.php:358` (`no_equipment_reason` cuenta como «covered») y la línea 641 (Done). El campo lo llena RH en `JoinRoster` (`roster-fields.tsx:65`: «Si no se le entregó ninguno, escribe por qué»).
- **Escenario:** RH da de alta a 10 personas sin entregarles silla ni equipo y escribe «Usa su propio equipo». La fila 5.7 sale **Cumple**, «10 de 10 personas con equipo confirmado o con la justificación de no recibirlo».
- **Contra la fuente:** la negativa válida es la que **firma la persona** con su motivo, por artículo (C-22, 10.3 obs. a 5.7). Eso ya existe como `EquipmentStatus::Refused`. Que el patrón no entregue es incumplimiento aunque lo justifique: «deberá justificar ante la autoridad del trabajo los motivos, pero estaría en incumplimiento» [RC, promovente 58], citado en C-22. Además, 5.7 a) obliga a dar la silla.
- **Impacto:** el expediente afirma que se cumple 5.7 con un texto que la propia STPS considera incumplimiento.
- **Arreglo:** que `no_equipment_reason` deje la fila en Partial o Missing, con la justificación como detalle; solo `Received` o `Refused` firmados por la persona cuentan como cubiertos.
- **CONFIRMADO**

### A3. NOM-037: el alta en el padrón siempre es «hoy», y las capacitaciones previas no cuentan
- **Dónde:** `app/Modules/Telework/Actions/JoinRoster.php:52` (`started_at => now()`, el único lugar que lo escribe) y `app/Modules/Telework/Support/TrainingDue.php:96` (`training.held_on >= started_at`).
- **Escenario:** el primer cliente tiene 30 personas que teletrabajan desde 2024. Las carga hoy y registra la capacitación que dio en marzo de 2026 (`held_on=2026-03-10`, que se acepta porque no es futura). El padrón de 5.1 dice «Desde 30/11/2026» para todas. `TrainingDue` ignora la capacitación de marzo, la fila 5.9 sale **Falta**, «Ninguna de las 30 personas tiene una capacitación registrada», y su vencimiento se corre a nov-2027. Lo mismo le pasa a quien se capacitó como aspirante un día antes de entrar al padrón.
- **Impacto:** no se puede cargar la historia real. El listado 5.1 (C-05) muestra fechas de alta falsas y 5.9 contradice la evidencia que el cliente sí tiene. El vencimiento anual sale mal en los dos sentidos.
- **Arreglo:** pedir la fecha de alta real en `JoinRoster` (no futura) y contar toda capacitación del centro en los 12 meses anteriores, no solo las del periodo. Si se quiere esa regla, escribirla en C-24, que hoy no la menciona.
- **CONFIRMADO**

---

## Medio

### M1. NOM-037 5.1: al listado del expediente le faltan género, actividades y perfil de puesto, y la fila dice «Cumple»
- **Dónde:** `app/Modules/Telework/Support/Dossier.php:112-135` (`roster()` solo da nombre, puesto, %, desde y, si se puede, estado civil, teléfono y domicilio), `resources/js/components/telework/dossier-roster.tsx`. La fila 5.1 sale Done con solo tener a una persona activa (`ComplianceRows.php:475`).
- **Escenario:** el inspector pide el listado 5.1 y el expediente impreso no trae b) género, d) actividades ni e) perfil de puesto (solo el título). Esos datos se capturan (`activities`, `job_profile`, el género del roster), pero no salen en el expediente.
- **Impacto:** el documento que se presenta no tiene 3 de los 11 datos del 5.1, aunque C-04 promete «el padrón tiene los 11 datos».
- **Arreglo:** agregar género, actividades y perfil de puesto a `Dossier::roster()` y a su tabla.
- **CONFIRMADO**

### M2. NOM-037, política escrita con preguntas: el inciso h) (lactancia) contradice 5.2 h) y queda «cubierto»
- **Dónde:** `app/Modules/Telework/Support/Writing/PolicyTemplate.php:61-63` y `:87` (el propio `TODO-LEGAL` lo reconoce), y la sección `h` de la línea 93.
- **Escenario:** RH escoge «Dos descansos de 30 minutos». La política publicada dice «Las personas en periodo de lactancia tienen dos descansos de 30 minutos». Con eso es la empresa la que fija la modalidad, cuando 5.2 h) y el art. 170 LFT dicen «pudiendo elegir» la trabajadora. Tampoco dice «durante un máximo de seis meses» ni «determine el horario», y aun así el inciso h) se marca como cubierto.
- **Impacto:** se presenta ante la STPS una política que le quita un derecho a la trabajadora y declara cubierto un inciso que no cumple. Hay 12 marcas `TODO-LEGAL` en `Telework/Support/Writing/`, y C-19 exige que un abogado las valide **antes de producción**. El cliente llega con esos textos sin validar.
- **Arreglo:** que el texto de h) diga que ella elige entre las dos formas, por un máximo de seis meses, y en qué horario. Bloquear «Escribir con preguntas» hasta que el abogado firme los `TODO-LEGAL`. También revisar que la sección `e` fija «de lunes a viernes» para cualquier empresa.
- **CONFIRMADO**

### M3. Ley Silla R4: un puesto con resultado B o C con un área de descanso compartida sale «Falta asiento»
- **Dónde:** `app/Modules/Seating/Support/ComplianceRows.php:109-117` y `usableSeats()` (`:223-234`): solo cuentan los asientos que tienen el `position_id` del puesto. Un asiento de área de descanso puede no tener puesto (`SeatRequest` y `SaveSeat` lo permiten, y R5 y R6 lo tratan como si sirviera a todos).
- **Escenario:** un puesto con Figura 1 = C (asiento «en un lugar determinado dentro del centro») y un comedor con 10 sillas registrado sin puesto. R5 sale Cumple, pero R4 «Asientos en cada puesto» sale **Falta**, 1. El test de R5 (`ComplianceRowsTest.php:191-203`) arma justo este caso y nunca revisa R4.
- **Impacto:** un «Falta» falso en el expediente, y RH termina inventando asientos por puesto para que se ponga en verde.
- **Arreglo:** en los puestos B o C, que R4 cuente también los asientos de descanso sin puesto, o que R4 se limite a los puestos con resultado A.
- **CONFIRMADO**

### M4. Ley Silla R9: una canalización vieja cubre para siempre los malestares nuevos
- **Dónde:** `app/Modules/Seating/Support/ComplianceRows.php:170-175` y `ComplianceFacts.php:72,91`. `MedicalReferral` no tiene `assessment_id` ni se compara con la fecha de la evaluación: basta que la persona tenga cualquier canalización alguna vez.
- **Escenario:** a la persona se le evaluó en 2025 con f=3 y se le canalizó. En 2026 se le reevalúa y vuelve a salir con f=3. R9 «Quien tiene malestares, canalizado» sale **Cumple** sin una canalización nueva.
- **Impacto:** un «Cumple» falso en la Quinta J.
- **Arreglo:** contar solo la canalización con `referred_on >= signed_at` de la evaluación vigente, o ligarla a la evaluación.
- **CONFIRMADO.** Aparte, solo f=3 dispara la canalización. La opción 2 («dolor y/o pesadez ocasional en piernas y/o espalda») también son «signos o síntomas» (Quinta J), y C-11 no fija el umbral: **PLAUSIBLE**; documentar el umbral en C-11 o incluir f=2.

### M5. Ley Silla: cambiar el piso o las pausas del puesto no marca la reevaluación (C-07)
- **Dónde:** `app/Modules/Seating/Actions/SavePosition.php` no toca las evaluaciones. `FlagReassessment::changed()` (`FlagReassessment.php:35-45`) solo reacciona al cambio de puesto, de calzado y de malestar.
- **Escenario:** RH pone tapete antifatiga (`default_surface` de 3 a 1) o quita las pausas programadas (`default_pauses` de 1 a 3). Las evaluaciones firmadas siguen «vigentes» con el puntaje viejo hasta 12 meses. R2 sale Cumple, y el registro de la Quinta C describe condiciones que ya no existen.
- **Contra el criterio:** C-07 dice reevaluar «antes si cambia el puesto, el calzado, el piso, las pausas o se reporta un malestar».
- **Arreglo:** cuando cambie una condicionante del puesto (a, b, c, e o g), marcar `reassessment_due` en las evaluaciones firmadas de ese puesto.
- **CONFIRMADO**

---

## Bajo

### B1. Ley Silla: el plazo de reevaluación no lo puede cambiar RH
- `config/seating.php` (`reassessment_months=12`) es de toda la plataforma. C-07: «RH puede cambiar el plazo». No hay un ajuste por empresa (comparar con `TeleworkSettings`). **CONFIRMADO.** Arreglo: un ajuste por empresa, como el periodo de NOM-037.

### B2. Ley Silla R2 «Cumple» con puestos registrados pero sin personas asignadas
- `ComplianceRows.php:85-90`: con puestos y sin asignaciones, no hay a quién evaluar ni nada vencido, y la fila sale Met («Sin pendientes»). Solo R1 lo advierte. Escenario: un centro con 3 puestos de pie y ninguna persona asignada sale «Cumple» en la evaluación individual sin una sola evaluación. **CONFIRMADO.** Arreglo: con puestos elegibles y cero asignaciones, que R2 quede Pending o Missing.

### B3. Ley Silla: un centro que declaró «sin puestos de pie» sale con «Falta» en R10, R12 y R13
- `ComplianceRows.php:61-62,177-186`: R10, R12 y R13 no miran `no_standing_positions`. `RouteStages` sí marca el centro como «No aplica», pero `CenterBoard` y el `Dossier` imprimen «Falta» en el reglamento, el diagnóstico y la Comisión. C-03: «No se le exige más». Además, para R2 y R4 en «No aplica», `DossierLines::of` usa el texto de R5 y R11 («ningún puesto con resultado B o C»). **CONFIRMADO.** Arreglo: que esas filas sean NotApplicable si el centro declaró nadie de pie, con un texto propio para cada fila.

### B4. Ley Silla R10: un reglamento firmado pero no depositado sale «Advertencia», no «Falta»
- `ComplianceRows.php:177-186`: con Signed, `row('r10', 0, 1)` da Warning. LFT 424 IV y C-13: el reglamento «surte efectos desde el depósito», así que antes de depositarlo no existe. Además, ya depositado no hay forma de hacer una versión nueva (`DraftRegulation.php`: «ya está firmado y no se edita»). **CONFIRMADO.** Arreglo: Missing hasta el depósito, y versiones para revisarlo.

### B5. Ley Silla R7: lo cumple una medida «Planeada» sin fecha ni responsable
- `ComplianceRows.php:140-157` cuenta cualquier medida no cancelada del puesto o de la evaluación, aunque sea anterior a ella. C-10 pide «estado, responsable, fecha y evidencia». **CONFIRMADO.** Arreglo: exigir la fecha compromiso y una medida posterior a la evaluación vigente.

### B6. Ley Silla, conteos del expediente: entran personas dadas de baja y evaluaciones viejas
- `Dossier.php:91-102` (`levels`) y `DossierLines::people` toman la última evaluación firmada de **toda persona que la tuvo alguna vez**. No filtran a quien ya no ocupa un puesto: `EndOnDeactivationOrMove` cierra la asignación, pero la evaluación sigue firmada. R3 cuenta como pendientes de acta también las evaluaciones viejas que ya se reemplazaron. Escenario: 20 personas evaluadas y 5 se van; el expediente sigue diciendo «20 personas con evaluación firmada» con su reparto por nivel. **CONFIRMADO.** Arreglo: usar el mismo `currentOfPeople` que R2.

### B7. Ley Silla: reemplazar una evidencia o foto borra la anterior
- `SaveMeasure.php` y `SaveSeat.php` (`$this->files->delete($replaced)`): al subir una evidencia o foto nueva, la anterior se borra del disco. C-17: no hay borrado y se conserva el ejercicio en curso y el anterior. **CONFIRMADO.** Arreglo: guardar la historia de las evidencias, sin borrar.

### B8. NOM-037: los criterios se contradicen sobre qué sección se aplica al nuevo domicilio
- C-14: «La Sección II también se aplica cuando cambia el lugar (6.7)». C-26: el cambio de domicilio da un «Nuevo lugar con su lista Sección I». El código sigue a C-14 para quien ya está activo (`SubmitNotice.php:125`). Sus preguntas están redactadas para un lugar en uso («el lugar que usted utiliza»), no para uno propuesto. **CONFIRMADO** (contradicción de documentos). Arreglo: decidir y corregir uno de los dos criterios.

### B9. Detalles menores
- C-24 dice avisar con «menos de 30 días»; `TrainingDue::warningOf` avisa un mes antes (28 a 31 días). Es inofensivo, pero no es lo que dice el criterio.
- El encabezado de `docs/normas/nom-037/criterios.md` dice «Versión 1.1» y el historial llega a 1.2.
- `StartAssessment.php:55` usa la última respuesta de salud de la persona aunque sea de hace años (`person_provided_health_data=true` con un dato viejo). La Comisión puede corregirla, pero la marca «sin información de la persona» no aparece.
- Privacidad, para el agente correspondiente: `Telework/Support/Dossier.php:165` manda `note` (las observaciones de la Comisión) aunque su comentario dice «never its notes or plan».

---

## Lo que revisé y está bien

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

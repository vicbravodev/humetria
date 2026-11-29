# Reclutamiento e Ingreso: diseño

Fecha: 2026-11-26. Estado: **aprobado por Victor (2026-11-26)**. Plan: `docs/superpowers/plans/2026-11-26-recruitment.md`.

- Investigación de origen, con fuentes, requisitos R1–R26 y decisiones D1–D7:
  `docs/superpowers/specs/2026-11-26-recruitment-research.md`.
- Este documento dice **qué** se construye y **dónde vive**. El orden de trabajo va en el plan.
- Marcas:
  - **[Victor]**: decisión de Victor.
  - **[mía]**: mi propuesta, que él puede corregir.
  - **[builder]**: queda a criterio de quien construye.

## 1. Para qué

Las empresas de oficina que serán los primeros clientes contratan hoy con correos, hojas de cálculo y bolsas de trabajo
sueltas. Cuando alguien entra, RH vuelve a capturar sus datos en Humetria. El módulo quiere:

- **Que contratar sea un flujo de Humetria.** Vacante → candidatos → entrevistas estructuradas → oferta → empleado con su
  expediente, sin recapturar nada.
- **Que la selección sea defendible.** Sin discriminación, con entrevista estructurada y evidencia, alineada con la LFT,
  la LFPDPPP y el requisito crítico de reclutamiento de la NMX-R-025 [Victor, D6].
- **Que el valor sea completo, no ambiguo** [Victor]. La IA ayuda con evidencia visible; nunca da un número opaco.

## 2. Metas, no metas y anti-metas

**Metas**

1. RH abre vacantes directo, sin aprobación, y un jefe habilitado las pide desde su portal con aprobación [Victor, D4].
2. Cada empresa tiene su página pública de vacantes, indexable por Google for Jobs, con postulación desde el celular sin
   cuenta.
3. Pipeline por plantilla con etapas tipificadas, kits de entrevista estructurada, scorecards, motivos de rechazo y
   avisos al candidato en cada cambio, incluido el rechazo.
4. IA opcional [Victor, D3]:
   - analizar la vacante;
   - redactar el anuncio;
   - revisar el lenguaje incluyente;
   - proponer preguntas de entrevista;
   - **evaluar al candidato criterio por criterio con la cita del CV**.

   La IA nunca decide sola.
5. Oferta versionada. Al aceptarse, «Contratar» crea al empleado y el módulo Ingreso abre su expediente con checklist de
   documentos y contrato del art. 25 [Victor, D2].
6. Privacidad de candidatos:
   - aviso y consentimientos versionados;
   - retención de 6 meses por omisión, modificable por la empresa;
   - bloqueo y luego borrado automático;
   - solicitudes ARCO [Victor, D7].
7. Métricas con definición estándar y paquete de evidencia para la NMX-R-025.
8. Humi lo conoce: conteos, estados y sugerencias, nunca personas.

**No metas** (fuera de este PR)

- Alta en el IMSS, IDSE y nómina [Victor, D2].
- APIs de OCC o Computrabajo, y feeds de Indeed o LinkedIn. En su lugar, un botón de «copiar anuncio».
- WhatsApp al candidato, que llega con la fase de personal operativo. **[mía]** Este PR avisa por correo.
- Sincronizar calendarios de Google o Microsoft y la autoagenda; la entrevista va con invitación `.ics` por correo.
- Psicometría propia.
- **Dominio propio de la página de vacantes** (`empleos.empresa.com`): está en el alcance, pero **va en su propio PR**
  después de este [Victor] (§11).

**Anti-metas** (fracaso aunque funcione)

- Que la IA rechace, avance u ordene candidatos por sí sola, o muestre un porcentaje sin explicación.
- Que un candidato pueda inferir datos de otro, o que una empresa vea candidatos de otra («buró laboral»).
- Que el formulario pida edad, sexo, estado civil, foto, salud o embarazo.
- Que el CV o las respuestas del candidato lleguen a logs, a PostHog o a la grabación de sesión.
- Que un jefe vea candidatos de vacantes que no son suyas.

## 3. Restricciones

Todas salen de `CLAUDE.md`:

- Monolito modular: entre módulos solo `Contracts`, `Events` y `Data`.
- TDD.
- Larastan `max` y TypeScript estricto.
- Tenant en cada tabla.
- Listas paginadas en el servidor.
- Pruebas de navegador por página.
- Logs en JSON.
- `RecordAudit` en lo sensible.

## 4. Enfoques considerados

| Enfoque | Trade-off | Elegido |
|---|---|---|
| A. Todo en un módulo Reclutamiento, expediente incluido | Directo, pero solo tendría expediente quien entró por una vacante; el alta manual o por importación se quedaría sin él | No |
| B. Reclutamiento + el expediente dentro de Organización | Organización ya es dueña del empleado, pero crecería con contratos, checklists y el portal de ingreso, que es otro tema | No |
| **C. Dos módulos: `Recruitment` e `Onboarding`**; Organización solo gana CURP, RFC y NSS y un contrato público para crear empleados | Un módulo por parte del negocio. Ingreso sirve a **todo** empleado nuevo y se puede vender solo | **Sí [Victor]** |

**Un solo PR** para todo, salvo el dominio propio [Victor].

## 5. Piezas y dónde viven

```
Recruitment (nuevo)    vacantes, requisiciones, página pública, candidatos, pipeline, entrevistas,
                       scorecards, ofertas, IA de apoyo, privacidad de candidatos, métricas, evidencia NMX
Onboarding  (nuevo)    expediente de ingreso de cualquier empleado nuevo: checklist de documentos,
                       datos del contrato, contrato del art. 25, avance
Organization (cambia)  CURP, RFC y NSS en el empleado; contrato público Hires
Compensation (cambia)  contrato público GradeSalaries (salario vigente por nivel)
Tenancy      (cambia)  casos recruitment y onboarding en Module; permisos; rol plantilla; ModuleRoutes
Billing      (cambia)  ambos módulos en todos los planes, sin límite de vacantes [Victor, D5]
Assistant    (cambia)  lectores, herramientas de conteo, sugerencias, criterios
```

### 5.1 Cambios fuera de los módulos nuevos

- **`Organization\Contracts\Hires`**: `hire(NewHireData): HireOutcome` (estado e id del empleado); `NewHireData` lleva el sexo
  que registra RH (`NewHireData::genders()`).
  - Envuelve la acción interna `CreateEmployee`, así que se reserva el asiento y se dispara `EmployeeCreated`.
  - `NewHireData` es público y usa strings o enums públicos. Hoy `EmployeeData` usa los enums internos `Gender` y
    `StaffGroup`.
  - Si el plan no tiene asientos, lanza una excepción pública que Reclutamiento muestra como «Tu plan no tiene lugares;
    amplíalo para contratar».
- **CURP, RFC y NSS** en `employees`:
  - cifrados en reposo con cast `encrypted` **[mía]**;
  - validados con su formato;
  - sin unicidad global; únicos por tenant cuando existen.
  - El cifrado de Laravel da un texto distinto cada vez, así que la unicidad va en una columna hash aparte
    (HMAC con la llave de la app), con índice único por tenant.
  - Los captura Ingreso, no Reclutamiento: al candidato no se le piden.
  - Se agregan a `PersonalDataRedactor` (ya los cubre por patrón) y a `RedactSensitiveData`, con su test.
- **Sexo del contratado.** Hoy la columna admite nulo (se relajó para sindicatos), y el muestreo de NOM-035 lo usa.
  - «Contratar» le pide a RH el sexo de la persona (lo pide también el alta en el IMSS) y el área, que viene llena con la
    de la vacante y es obligatoria cuando la vacante no tiene. `Hires` crea al empleado completo, y `EmployeeCreated`
    llega a una persona que el `Roster` ya encuentra: Asistencia, Difusión, Teletrabajo y Ley Silla la ven desde su
    primer día (revisión final, C1).
  - Al recontratar, el sexo que ya tiene el registro se queda; el de RH solo llena uno vacío.
  - Un movimiento interno no pide ninguno de los dos: la persona ya está completa.
  - Ingreso confirma el sexo con la CURP, que lo trae en la posición 11: si no coincide, la persona lo dice y RH ve el
    aviso en su expediente.
  - Nunca se le pregunta al candidato **[mía]**: lo registra RH ya que la persona aceptó su oferta.
- **Candidato interno**:
  - `Hires` no crea un empleado si el candidato ya es empleado.
  - En ese caso Reclutamiento registra un **movimiento interno** por un contrato público nuevo
    `Organization\Contracts\Moves`, que hace falta construir. Hoy `UpdateEmployee` sobrescribe el registro completo y
    solo dispara `EmployeeMoved` si cambia el centro.
  - La acción nueva cambia puesto, nivel o centro y dispara `EmployeeMoved` (o un evento nuevo de cambio de puesto),
    también cuando el centro no cambia **[mía]**.
  - Es la trampa que documenta Personio: el candidato interno que duplica su perfil.
  - **Cómo se postula** [Victor]: sección **«Vacantes internas»** en su portal `/me` (NMX req. 8). Ve las vacantes
    marcadas como internas o mixtas y se postula con un clic: el sistema ya sabe quién es y la postulación queda ligada
    a su `employee_id`, sin duplicar. RH también puede marcar a mano a un candidato como empleado interno.
  - **Quién la ve** [Victor, 2026-11-27]: solo RH (con permiso de Reclutamiento) y quienes entrevistan en esa vacante.
    El jefe actual de la persona no recibe aviso ni la ve en su portal, salvo que sea entrevistador o jefe que contrata
    de esa misma vacante. Así la persona se postula con confianza.
- **`Compensation\Contracts\GradeSalaries`**: `current(category, level): ?GradeSalaryData`.
  - Si la empresa no tiene el módulo Compensación, el rango de la vacante se captura a mano.
  - Humi no lo usa: la regla de Compensation de «nunca un salario» sigue igual.

## 6. Reclutamiento

### 6.1 Modelo de datos

Basado en el consenso de Greenhouse y Lever y en HR Open (investigación §2.2 y §3.3). Todas las tablas llevan `tenant_id`
y `BelongsToCurrentTenant`.

| Tabla | Qué guarda | Notas |
|---|---|---|
| `requisitions` | Plaza pedida por un jefe: puesto, nivel, centro, área, número de plazas, motivo (nueva o reemplazo de quién), rango salarial, justificación, estado (`pending`/`approved`/`rejected`/`withdrawn`), quién la pidió | Al aprobarse crea la vacante y **bloquea** nivel, plazas y rango |
| `requisition_approvals` | Paso de la cadena: aprobador, orden, decisión, nota, fecha | §6.3 |
| `vacancies` | El puesto que se recluta | Ver los grupos de campos abajo de la tabla |
| `vacancy_openings` | Cada plaza: estado, quién la cubrió, motivo de cierre | `positionOpenQuantity` de HR Open; Greenhouse `openings` |
| `job_criteria` | Requisitos del perfil: texto, tipo (indispensable o deseable), orden | **Columna vertebral**: el anuncio, el kit de entrevista y la evaluación de la IA salen de aquí |
| `pipeline_templates`, `pipeline_stages` | Plantillas por empresa; cada etapa con su **tipo fijo** (`applied`, `screening`, `interview`, `assessment`, `offer`, `hired`) | `applied` y `hired` no se mueven ni se borran; la vacante copia la plantilla al crearse |
| `candidates` | La persona: nombre, correo, teléfono, CV, LinkedIn opcional | **Nunca** edad, sexo, estado civil, foto ni salud (R7). Único por correo dentro del tenant: una persona, N postulaciones. Una postulación pública con un correo conocido crea otro candidato marcado `possible_duplicate`, que RH une; nunca escribe sobre el conocido (revisión final, I2) |
| `applications` | Candidato × vacante: etapa actual, fuente (catálogo, obligatoria), respuestas a las preguntas de la vacante, disposición (`active`/`rejected`/`withdrawn`/`hired`) con motivo de catálogo y fecha, quién la decidió | R14, R16, R20 |
| `stage_transitions` | Historial inmutable: de, a, quién, cuándo | Alimenta las métricas (R17); solo inserción |
| `rejection_reasons`, `sources` | Catálogos por empresa con semilla inicial | La semilla se define en el plan |
| `interview_kits`, `kit_questions` | Por etapa de la vacante: preguntas ligadas a un `job_criterion`, en orden fijo, con escala de 4 puntos y anclas | R19; la IA puede proponerlas |
| `interviews` | Fecha y hora, entrevistadores (miembros del panel o jefes del portal), lugar o enlace | Manda `.ics` por correo |
| `scorecards` | Por entrevistador y entrevista: calificación por pregunta y criterio, recomendación global (Definitivamente no / No / Sí / Definitivamente sí, sin punto medio), notas | **Independiente**: nadie ve las de otros hasta mandar la suya (Ashby) |
| `offers` | Versionadas: salario, fecha de inicio, tipo de contrato, periodo de prueba, condiciones; estados `draft`/`pending_approval`/`approved`/`sent`/`accepted`/`declined`/`withdrawn` | Si el salario sale del rango de la vacante pide aprobación (§6.3) |
| `ai_assessments` | Por postulación: versión del modelo, fecha, criterios evaluados (Cumple / Parcial / No cumple / Sin dato + cita del CV), resumen «Cumple N de M», quién la pidió | Nunca cambia la etapa ni la disposición |
| `candidate_consents` | Por candidato: versión del aviso de privacidad aceptada, finalidad (`process`, `talent_pool`, `ai_assessment_notice`), fecha, revocación | R10, R11 |
| `data_requests` | Solicitudes ARCO de candidatos: tipo, fecha, plazo (20 días), estado, quién atendió | R13 |
| `recruitment_settings` | Por empresa: aviso de privacidad, retención (6 meses por omisión), plazo de la bolsa de talento, plantillas de correo, IA encendida o apagada, texto de la declaración de no discriminación | — |

**Campos de `vacancies`**

- **Puesto:** título, nivel (`JobGrades`), centro (`WorkCenters`), área, modalidad (presencial / híbrida / remota), tipo
  de empleo con el catálogo de Google (`employmentType`).
- **Salario:** rango con unidad.
- **Anuncio:** descripción, preguntas de la vacante (texto, sí/no, opción, archivo; cualquiera puede ser eliminatoria).
- **Estado:** `draft`/`open`/`paused`/`closed`, fechas de publicación y cierre, slug público.
- **Origen:** `hr` o `requisition` (con la requisición).
- **Equipo:** hiring manager, entrevistadores, IA encendida o apagada para esta vacante.

**Archivos.** CV y adjuntos van a `RecruitmentFiles`, que copia el patrón `EvidenceStore`:
- disco privado `recruitment_files`;
- `StorageGuard`;
- descarga solo por stream tras autorizar.

Admite PDF y DOCX. DOCX es nuevo: se valida el tipo por contenido y no se reinterpreta, solo se guarda y se sirve como
descarga **[builder]**.

### 6.2 Flujo

```
RH abre vacante ───────────────┐
Jefe pide requisición → aprobaciones → vacante (bloquea nivel, plazas, rango)
                               ▼
                 vacante draft → (IA: analizar, redactar, revisar lenguaje) → open
                               ▼
     página pública /empleos/{empresa}/{vacante} ← candidato se postula (sin cuenta)
                               ▼
     applied → screening → interview(s) → assessment → offer → hired
        │ cada cambio: stage_transition + correo al candidato
        └ rechazo o retiro en cualquier etapa: motivo + correo (con envío retrasado configurable)
                               ▼
     oferta aceptada → «Contratar» → Hires (o Moves si es interno) → EmployeeCreated
                               ▼
     Onboarding abre expediente · Leave otorga vacaciones · Disclosure pide políticas · invitación al portal
```

- **Etapas.** Una postulación avanza **solo por una persona**. Cada cambio guarda quién lo hizo. Mover a `hired` exige
  una oferta aceptada.
- **Preguntas eliminatorias.** Una respuesta eliminatoria **no rechaza sola**: marca la postulación «No cumple requisito
  indispensable» y RH la rechaza en lote con un clic.
  - Es R20 (LFPDPPP 26 fr. II): nada automático.
  - Workable rechaza solo; aquí no **[mía]**.
- **Cierre de la vacante.** Al cubrir todas sus plazas o al cerrarla a mano:
  - la página responde 410;
  - se avisa a la Google Indexing API (§6.6);
  - las postulaciones aún en proceso terminan (`closed`, en su etapa) con un paso propio en su historia (evento
    `closed`), sin correo: RH que quiera avisarles las rechaza en lote, con el correo de rechazo, antes de cerrar. Desde
    ese momento corre su retención (revisión final, I1). Las métricas no cambian: el paso no mueve de etapa.

### 6.3 Aprobaciones

- **Requisición.** Un solo paso **[mía]**:
  - quien la pide ya es el jefe del área;
  - la aprueba o rechaza RH: cualquier miembro del panel con `approve-requisitions`, acotado por área.

  Así se lee a Victor («el jefe la pide; RH la puede crear sin aprobación»), y no hace falta abrir el portal a jefes que
  no tienen la bandera. `requisition_approvals` guarda un paso, pero admite más si un cliente pide cadena. Un
  recordatorio a RH si pasan N días **[builder]**.
- **Oferta.** Pide aprobación solo si el salario sale del rango de la vacante o si la empresa lo exige siempre (ajuste en
  `recruitment_settings`). La aprueba un miembro con `approve-offers`.
- Cada decisión queda en `RecordAudit`.

### 6.4 El jefe en su portal `/me` [Victor, D4]

- **Quién.** RH habilita desde el panel, empleado por empleado, quién es «jefe que contrata».
  - Es una bandera de Reclutamiento sobre el `employee_id`, no un rol del panel.
  - Sin la bandera, el portal no muestra nada de reclutamiento.
- **Qué ve.** Una sección «Contratación» vía `WorkerSection`:
  - pedir una requisición;
  - sus requisiciones y su estado;
  - las vacantes donde es hiring manager o entrevistador;
  - de cada candidato de esas vacantes: ficha, CV, resumen de la IA, kit de entrevista;
  - dar su scorecard;
  - (aprobar no le toca: lo hace RH, §6.3).
- **Seguridad.** Todo lo que muestra datos de un candidato va detrás de `RequireRecentProof` (llave o passkey reciente).
  Ver un CV o una ficha queda en `RecordAudit`.
- **Límite.** No mueve etapas, no rechaza y no hace ofertas: eso es de RH en el panel **[mía]**. Su voz es la scorecard y
  la recomendación.

### 6.5 El panel de RH

Pantallas, partiendo de las más parecidas que ya existen (`CLAUDE.md`, design system):

| Pantalla | Qué tiene |
|---|---|
| Vacantes | Lista paginada con conteos por etapa; pestañas Abiertas / Borradores / Cerradas con conteo |
| Vacante | Kanban por etapa con acciones masivas (mover, rechazar con motivo), perfil y criterios, equipo, anuncio, preguntas |
| Candidato | Ficha, CV, postulaciones, historial, scorecards, evaluación de la IA, oferta |
| Requisiciones | Lista y aprobación |
| Ofertas | Borrador, aprobación, envío y registro de aceptación (respaldo manual con la carta firmada adjunta) |
| Métricas | Tablero §6.8 |
| Ajustes | Aviso de privacidad, retención, plantillas de correo, catálogos, plantillas de pipeline, IA, declaración |
| Privacidad | Solicitudes ARCO, candidatos bloqueados, exportación de datos de un candidato |

**Permisos nuevos** en `PermissionCatalog` (`requiresModule: recruitment`):

- `view-recruitment`
- `manage-vacancies`
- `review-candidates` (sensible)
- `approve-requisitions`
- `approve-offers`
- `manage-recruitment-settings`
- `manage-candidate-privacy` (sensible)

Se suma un rol plantilla «Reclutamiento». Todos se acotan por área con `PermissionAreas`.

### 6.6 Página pública de vacantes

- **Rutas.** `/empleos/{empresa}` (lista) y `/empleos/{empresa}/{vacante}` (detalle y formulario), en
  `routes/recruitment-public.php`.
  - Sin sesión ni cookies.
  - En `IndexablePages` y `SsrPages`, con sus tests.
  - En la lista pública de `RouteSecurityTest`, con su razón.
- **Marca.** El logo y el acento de la empresa (`CompanyBranding`).
- **Contenido de cada vacante.**
  - Título, centro, modalidad, tipo y rango salarial.
  - Descripción y requisitos.
  - La **declaración fija** de no discriminación y de no pedir certificados de no embarazo ni VIH (R6).
  - JSON-LD `JobPosting` con todas las propiedades requeridas y recomendadas (investigación §3.4).
  - Open Graph para compartir por WhatsApp.
  - Botón «copiar anuncio» con el texto listo para OCC, Computrabajo o Indeed.
- **Formulario.**
  - Nombre, correo, teléfono, CV y las preguntas de la vacante.
  - El aviso de privacidad de la empresa con casillas separadas: el proceso, que es obligatoria; la bolsa de talento,
    opcional; y el aviso de que se usa IA de apoyo, si está encendida.
  - Protegido como el canal de denuncias: `RejectCrossSiteRequests`, boleto firmado en lugar de CSRF, honeypot y throttle
    por dirección. Las piezas internas de Complaints se copian como patrón.
- **Al postularse.** El candidato recibe un correo de confirmación con un **enlace personal de un solo uso** hacia su
  estado, donde puede retirarse o pedir sus datos (ARCO). El enlace se renueva por correo, igual que WorkerAccess. Es el
  portal del candidato al estilo MyGreenhouse, mínimo **[mía]**.
- **Aceptación de la oferta** [Victor]. El candidato la ve en su enlace personal y pulsa «Acepto» o «Declino». Se
  guarda la versión exacta de la oferta, la fecha y hora en UTC, la dirección IP y el agente del navegador, como
  evidencia. RH puede registrarla a mano como respaldo, adjuntando la carta firmada si la hay. Una oferta vencida o
  reemplazada por otra versión ya no se puede aceptar.
- **Google Indexing API** [Victor: aprobada]. Avisa al publicar y al cerrar.
  - Cuenta de servicio de Google: servicio externo nuevo, detrás de un contrato con su fake (`Http::fake()` en tests).
    La llave va en `config/*.php` + `.env.example`, sin secretos.
  - Sin ella, el cierre sigue respondiendo 410 y Google lo nota al volver a rastrear.

### 6.7 IA de apoyo [Victor, D3]

**Texto del CV** [Victor].
- PDF con `smalot/pdfparser` (dependencia nueva aprobada; PHP puro, sin binarios). DOCX sin librería: `ZipArchive` +
  `word/document.xml`. Un PDF escaneado sin texto queda «Sin texto legible» y la evaluación no corre.
- **Limpieza antes de la IA**, además de `redact()`:
  - el nombre del candidato, que se conoce, en todas sus variantes;
  - correos, teléfonos, CURP y RFC (ya los cubre `PersonalDataRedactor`);
  - fechas de nacimiento y edades explícitas («35 años»);
  - y una instrucción al modelo de no considerar edad, sexo, estado civil, foto, origen ni religión aunque aparezcan.
  - Un test exige que el texto que llega al agente no contiene el nombre ni esos patrones.

**Cómo se llama.** Todo por `Assistant\Contracts\AiAccess`:
- `available()`;
- `redact()`;
- `record()`.

**Garantías.**
- Ningún prompt ni respuesta con CV va a PostHog: el agente manda solo números a `$ai_generation`, como el de texto de
  encuestas, y un test lo exige.
- Ninguna función de IA cambia una etapa ni una disposición.
- Todas se pueden apagar por empresa y por vacante.

| Función | Entrada | Salida |
|---|---|---|
| Analizar vacante | Perfil, criterios, anuncio, rango | Huecos (sin rango, criterios vagos, requisitos que no vienen al caso) y frases discriminatorias marcadas con su motivo (edad, sexo, apariencia, estado civil; LFT 133, NMX §5.3.3.2.2) |
| Redactar anuncio | Perfil y criterios | Borrador que RH acepta, edita o descarta |
| Proponer preguntas | Criterios | Preguntas por criterio con anclas de 4 niveles para el kit |
| Áreas de oportunidad | Scorecards de una vacante cerrada | Dónde se atoró el proceso y qué criterio nadie evaluó |
| **Evaluar candidato** | CV redactado (sin nombre, foto, edad, sexo ni datos de contacto), criterios, respuestas | Por criterio: Cumple / Parcial / No cumple / Sin dato + **cita textual** del CV; resumen «Cumple N de M». Se guarda en `ai_assessments` con la versión del modelo |

- **Pantalla.** La evaluación del candidato se muestra con la leyenda «Punto de partida. La decisión es de quien entrevista».
- **Oposición.** El candidato que se opone a la IA (LFPDPPP 26 fr. II), al postularse o por ARCO, no se evalúa con IA, y
  su ficha lo dice.
- **Humi** sugiere sin hacer el trabajo: con `TellsLiveFacts` y la burbuja, por ejemplo «La vacante Contador Sr no tiene
  rango salarial. ¿La analizo?». El botón lleva a la función de la pantalla.

### 6.8 Métricas

Definiciones de la investigación §3.6, documentadas en la pantalla:

- **Time to fill:** de la requisición aprobada, o de la vacante abierta por RH, a la oferta aceptada (ISO/TS 30430).
- **Time to hire:** de la postulación a la oferta aceptada.
- **Conversión por etapa:** cuántos pasan de cada etapa a la siguiente.
- **Fuente de contratación.**
- **Aceptación de ofertas.**
- **% de plazas cubiertas con internos.**

Todo sale de `stage_transitions` y de los hitos, con filtros por centro, área y periodo. Son conteos de procesos, no
datos sensibles, así que no aplica el mínimo por grupo.

Cost per hire queda para después: exige capturar costos.

### 6.9 Privacidad y retención

- **Contratados.** Su CV se copia como documento del expediente de Ingreso. Su postulación (scorecards, evaluación de la
  IA, oferta) queda en Reclutamiento ligada al empleado y no corre la retención de candidatos: se conserva mientras dure
  la relación laboral, para quality of hire, y luego aplica la retención de la empresa **[mía]**: Reclutamiento escucha
  `EmployeeDeactivated`, lee por el contrato `Newcomers` el día en que la persona se fue (`NewcomerEntry::$leftOn`) y lo
  guarda en el candidato (`employment_ended_at`, al inicio de ese día en el reloj de la empresa); el plazo corre desde ahí, y `EmployeeReactivated` lo borra (revisión final, I4).
- **Retención.** Al cerrar el proceso de un candidato no contratado:
  1. corre el plazo de la empresa (6 meses por omisión);
  2. el candidato pasa a **bloqueado**, sin aparecer en listas ni búsquedas;
  3. tras un plazo de bloqueo **[builder: 30 días]**, un job lo **borra** junto con sus archivos.

  Con consentimiento de bolsa de talento corre su propio plazo (2 años por omisión, modificable [Victor]), y 30 días
  antes se le pide renovar por correo.
- **ARCO.** El candidato pide desde su enlace. RH lo ve en «Privacidad» con el plazo de 20 días y exporta los datos del
  candidato, con notas, scorecards y evaluación de la IA, en un archivo.
- **Bitácora** (`RecordAudit`): ver o exportar el expediente de un candidato, evaluar con IA, decisiones de etapa,
  ofertas, aprobaciones, borrados.
- **Logs:** eventos `recruitment.*` sin CV ni respuestas. Las nuevas llaves sensibles van a `RedactSensitiveData` con su
  test.
- **Pantallas:** las del candidato entran en `UNRECORDED`.
- **Props.** Las páginas del jefe llevan solo los candidatos de sus vacantes, y un test lo afirma.
- **Lo que no se construye aquí:** la autodeclaración demográfica y la regla 4/5 (R25) quedan para después. Cuando
  lleguen, sí aplica el invariante de anonimato: tabla sin llave a la persona y `GroupMinimums`.

### 6.10 NMX-R-025 [Victor, D6]

- R5: el revisor de lenguaje (§6.7) y alertas al publicar.
- R6: la declaración fija.
- R4: el rango salarial.
- R19: los kits y scorecards.
- **Paquete de evidencia** (R26): un ZIP por periodo de 12 meses con anuncios publicados, la declaración, el
  catálogo de puestos (`JobGrades` y `GradeSalaries` si hay), los kits de entrevista y el procedimiento.
- Criterios en `docs/normas/nmx-r-025/criterios.md`, con el texto de referencia; entran solos al buscador de Humi.
- Ningún texto promete la certificación.

### 6.11 Correos

Plantillas por empresa con valores por omisión:

- postulación recibida;
- cambio de etapa (opcional por etapa);
- invitación a entrevista con `.ics`;
- rechazo (con envío retrasado configurable);
- oferta;
- renovación de la bolsa de talento;
- respuesta ARCO.

Sale por `Notifications/` del módulo, con el acento de la empresa, `tries=3` y `backoff=[60,300]`.

## 7. Ingreso (Onboarding)

**Cuándo arranca.** Con `EmployeeCreated`, venga de una contratación, de un alta manual o de una importación. Abre
expediente solo a quien entra (fecha de ingreso) en los últimos 30 días o después: una importación de personas que ya
trabajan ahí, o sin fecha de ingreso, no abre ninguno, y RH abre el de quien lo necesite a mano (`OpenOnHire::RECENT_DAYS`).
Una reactivación (`EmployeeReactivated`) siempre abre uno, sea cual sea la fecha: el reingreso desde el panel conserva la
fecha de ingreso original.

- `EmployeeCreated` solo se dispara cuando el empleado tiene centro. Una contratación siempre lo tiene: el de la vacante.
- Al alta sin centro (sindicato) no se le abre expediente solo; RH lo abre a mano **[mía]**.
- **Baja.** Con `EmployeeDeactivated`, el expediente abierto de la persona queda `cancelled`: no cuenta en «Ingresos» ni
  para Humi (tiene su pestaña, fuera de «Todos»), y un reingreso abre uno nuevo, nunca el viejo (revisión final, I3).

| Tabla | Qué guarda |
|---|---|
| `onboarding_files` | Uno en curso por empleado: estado (`collecting`/`review`/`complete`/`cancelled`), fechas |
| `document_requirements` | Catálogo por empresa con semilla: INE, CURP, constancia de situación fiscal, NSS, comprobante de domicilio, acta de nacimiento, cuenta para nómina, aviso de retención Infonavit si aplica. **Nunca** certificado de no embarazo ni prueba de VIH (LFT 133 fr. XIV; el catálogo lo impide) |
| `onboarding_documents` | Archivo por requisito: estado (`pending`/`uploaded`/`accepted`/`rejected`), motivo |
| `employment_contracts` | Los datos del art. 25 LFT (I–X): tipo de relación, periodo de prueba (hasta 30 días, o 180 para dirección o especialistas), servicios, lugar, jornada, salario, día y lugar de pago, capacitación, descansos y vacaciones, beneficiarios. Se generan como PDF con una plantilla por empresa |

**Flujo.**

1. La persona recibe su invitación al portal (`WorkerInvitations`).
2. En la sección «Mi ingreso» sube sus documentos y captura CURP, RFC, NSS y beneficiarios, que van a Organización por
   contrato.
   - **Art. 25 fracción I** [Victor, 2026-11-27]: también captura estado civil, nacionalidad y domicilio, que el contrato
     exige. Se piden solo aquí, a la persona ya contratada, **nunca** en la postulación (R7). El sexo y la edad salen de
     la CURP y la persona confirma el sexo. Mientras falte una fracción, el contrato no se imprime y dice cuál falta.
3. RH revisa y acepta o rechaza cada documento, con motivo.
4. El contrato se llena solo con la oferta aceptada (vía un contrato público de Recruitment que da los datos de la oferta
   de un empleado) más lo que capturó la persona.
5. RH lo imprime para firmar con la impresión del navegador y el membrete existente (`print-letterhead.tsx`), sin
   librería de PDF. El paquete de evidencia NMX sale como ZIP con `ZipArchive` (extensión de PHP, se declara
   `ext-zip`) **[mía]**.

**Firma del contrato** [Victor]. Se imprime y se firma en papel, que es lo que vale ante la autoridad laboral. Además,
la persona firma un **acuse** en su portal con su passkey (`WorkerSignatures`), que queda como evidencia de que lo
recibió y leyó; el acuse no sustituye la firma autógrafa y la pantalla lo dice.

**Archivos.** Disco privado `onboarding_files` con `StorageGuard` y `EvidenceStore`, que quita metadatos de imágenes.
Todo detrás de `RequireRecentProof` en el portal.

**Pantallas.**
- Panel: «Ingresos» (lista con avance y faltantes), «Expediente».
- Portal: «Mi ingreso».

**Humi:** conteos como «3 ingresos con documentos pendientes».

**Permisos:** `view-onboarding`, `review-onboarding-documents` (sensible), `manage-onboarding-settings`.

## 8. Humi

- **Contratos públicos de conteo:**
  - `Recruitment\Contracts\RecruitmentStanding`: vacantes abiertas, postulaciones por etapa, requisiciones pendientes,
    ofertas por responder, ARCO por vencer.
  - `Onboarding\Contracts\OnboardingStanding`.
- **Lo que se agrega en Humi:**
  - lectores en `Assistant/Support/Readers`;
  - `TellsLiveFacts` para sugerencias de la burbuja;
  - criterios en `docs/normas/reclutamiento/criterios.md` (LFT 3 y 133, LFPDPPP, art. 25, periodo de prueba) y
    `docs/normas/nmx-r-025/criterios.md`.
- `ModuleCoverageTest` exige ambos módulos.
- Nunca nombres de candidatos ni contenido de CV.

## 9. Planes

Ambos módulos van en todos los planes, sin límite de vacantes [Victor, D5]:

- se agregan a `config/billing.php`;
- casos en `Module` (con `keptWithoutPlan` según el resto);
- `ModuleRoutes`.

**Dependencia:** el PR que quita Enterprise y deja Integral como plan máximo. Se rebasa sobre él si entra antes.

## 10. Pruebas

Las de `CLAUDE.md`. Además, las que el diseño exige explícitamente:

**Arquitectura**
- Ninguna importación de internos ajenos: `Hires`, `Moves`, `GradeSalaries` y los `Standing` son los únicos puentes.

**Tenancy**
- Empresa A no ve candidatos, vacantes, expedientes ni archivos de B, por consulta y por URL (404).

**Privacidad**
- El formulario no acepta campos prohibidos.
- Ningún log, evento PostHog ni prop de una página de jefe trae CV ni respuestas de candidatos ajenos.
- La IA de evaluación recibe el texto ya redactado.
- La IA nunca cambia etapa ni disposición.
- Retención: el candidato se bloquea al vencer el plazo y se borra al vencer el bloqueo; con bolsa de talento corre el
  otro plazo.

**Portal del jefe**
- Sin bandera no ve nada.
- Sin prueba reciente recibe 403 `proofRequired`.
- Solo ve sus vacantes.

**Contratación**
- Sin asientos falla con el mensaje.
- Un candidato interno se mueve, no se duplica.
- `EmployeeCreated` abre el expediente.

**Página pública**
- JSON-LD válido.
- 410 al cerrar.
- Throttle, honeypot y boleto.

**Otras**
- Pruebas de navegador (`visitPage`) de cada página nueva, en claro, oscuro y a 375 px.
- `expectsDatabaseQueryCount` en el kanban y en métricas.

## 11. Dominio propio (PR aparte, después de este) [Victor]

`empleos.empresa.com` sirve solo la página de vacantes y el formulario. Va en su propio PR con validación dedicada:

- Cloudflare for SaaS (custom hostnames): servicio nuevo, requiere aprobación; el precio se verifica antes.
- Reconocer al tenant por host en las rutas públicas de vacantes.
- CSP y Traefik/Dokploy.
- Una pantalla para conectar el dominio, con el estado de verificación.
- `JobPosting` con la URL canónica en el dominio de la empresa.

Este PR deja las rutas públicas listas para resolverse por slug o por host, sin implementar el host.

## 12. Abierto (de Victor) y a criterio de quien construye

**Resuelto por Victor (2026-11-26)**

- Dependencia `smalot/pdfparser` y nivel de limpieza del CV (§6.7).
- Candidato interno por «Vacantes internas» en `/me`, más marca manual de RH (§5.1).
- Aceptación de la oferta por el candidato en su enlace, con respaldo manual de RH (§6.6).
- Contrato impreso y firmado en papel, más acuse con passkey en el portal (§7).
- Cuenta de servicio de Google para la Indexing API (§6.6).
- Bolsa de talento: 2 años por omisión, modificable (§6.9).

**Resuelto por Victor (2026-11-27)**

- Datos del art. 25 fracción I (estado civil, nacionalidad, domicilio) en «Mi ingreso», solo tras la contratación (§7).
- La postulación interna la ven solo RH y quienes entrevistan; el jefe actual no (§5.1).

**[builder]**

- Semillas de catálogos (motivos de rechazo, fuentes, plantilla de pipeline, documentos).
- Plazo de bloqueo antes de borrar.
- Escalamiento de requisiciones sin respuesta.
- Si una importación masiva abre expediente.
- Diseño visual partiendo de las pantallas existentes más parecidas.

## 13. Diseño de pantallas aprobado

Victor aprobó las 37 pantallas el 2026-11-27, en el lienzo de Claude Design «Reclutamiento e Ingreso · pantallas»
(https://claude.ai/artifact/LwWUZztEZAsb3qjCLzJeKi), hecho con el design system «Humetría». El PR enlaza este lienzo y
cada pantalla se construye replicándolo con las piezas que nombra la nota junto a cada una.

Cambios que pidió en su revisión:

- **Vacantes:** cada vacante es un renglón con el puesto y su estado, el lugar y una barra de plazas cubiertas; una tira
  con las seis etapas (número grande, etapa abajo, las de 0 apagadas, la que pide atención subrayada, cada número lleva
  al proceso en esa etapa); lo que toca hacer («12 por revisar», «1 oferta por responder») y la fecha de publicación.
  Así lo resuelven Workable, Ashby y Personio, en vez de una tabla con una columna por etapa.
- **Proceso de la vacante:** columnas de al menos 272 px que se desplazan de lado dentro de su caja cuando no caben;
  cada etapa en un carril gris con su conteo. La tarjeta muestra el nombre (sin iniciales) y la fuente, el siguiente
  paso con su ícono, la barra de requisitos que cumple según la IA o de evaluaciones recibidas, la alerta si no cumple un
  indispensable (que se acomoda en dos líneas) y un pie con la casilla para elegir en lote, el tiempo en la etapa
  (resaltado si va atrasada) y «Mover a…». El nombre lleva a la ficha completa del candidato.

En el lienzo, cada pantalla trae un ajuste para que el menú lateral funcione sin el origen de la página; ese ajuste
es solo del lienzo y no pasa al código.

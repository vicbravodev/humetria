# Reclutamiento: investigación previa al diseño

Fecha: 2026-11-26. Estado: **investigación, no diseño**. Nada de esto está decidido; al final hay una propuesta de
alcance y las decisiones que faltan.

**Cómo leer las marcas**

- **Fuerza** de cada requisito:
  - **LEY-MX**: obligatorio en México.
  - **CERT-MX**: norma voluntaria y certificable (NMX).
  - **GUÍA**: norma ISO o profesional.
  - **REF**: referencia extranjera; obliga solo si hay nexo con la UE o EE. UU.
  - **DE-FACTO**: formato de la industria.
- **Confianza** de cada dato:
  - **[NV]**: no verificado.
  - **[2ª]**: fuente secundaria.
  - **(proveedor)**: cifra de marketing del propio proveedor.

---

## 1. Resumen

1. **Mercado.** Todo ATS serio separa *persona* de *postulación*, maneja etapas configurables con un tipo fijo, rechazo con
   motivo de catálogo, fuente por candidatura, página de empleo, scorecards, oferta y paso automático al expediente del
   empleado. Las requisiciones formales con headcount son premium en todos los productos que las tienen.
2. **México.** Las suites locales (Buk, Runa, Factorial, Pandapé) venden el ATS como un módulo más, por empleado.
   - El diferenciador local no es el ATS: es el puente a contrato, IMSS y nómina.
   - El personal operativo se recluta por WhatsApp: 58 % lo prefiere para el primer contacto (OCC, 2025).
   - Ninguna suite para pymes lo resuelve bien. Solo lo hacen jugadores enterprise (Emi, Paradox, Talkpush).
3. **Estándares.** Definen el qué y no dejan mucho a la imaginación:
   - Proceso: ISO 30405:2023.
   - Datos: HR Open.
   - Publicación: schema.org JobPosting.
   - Entrevista estructurada como mejor predictor: Sackett 2022.
   - Métricas: ISO/TS 30430 y ANSI/SHRM.
   - Datos personales y decisiones automatizadas: LFPDPPP 2025.
   - Vacantes sin discriminación, con tabulador y entrevista estructurada: NMX-R-025.
4. **Humetria.** Ya tiene casi todo alrededor: personal, centros, tabulador, WhatsApp, canal público, bitácora y Humi. Pero
   faltan contratos públicos para conectarlo:
   - crear un empleado desde otro módulo;
   - leer el salario por nivel;
   - la liga entre usuario y empleado;
   - CURP, RFC y NSS en el empleado.

---

## 2. Qué ofrece el mercado

### 2.1 Productos revisados

**Globales:** Greenhouse, Lever, Ashby, Workable, Teamtailor, Recruitee, BambooHR, Personio, Factorial.

**México y LatAm:** Runa, Buk, Humand, Worky, Bizneo, Talana, Pandapé, Kenjo, Rankmi, Evaluar, Hireline, Emi, Paradox,
Harver, Talkpush.

### 2.2 Modelo de datos de consenso

El modelo sale de las APIs públicas: Greenhouse Harvest, Lever v1, Ashby, Teamtailor y Personio v2.

| Concepto | Cómo lo modelan | Fuente |
|---|---|---|
| Persona ≠ postulación | Candidate/Contact 1—N Application/Opportunity; cada postulación es a un job | Greenhouse Harvest, Lever v1 |
| Job ≠ anuncio ≠ plaza | Job (puesto), Job Post (anuncio público, puede haber varios), Opening (cada plaza de headcount, con motivo de cierre) | Greenhouse, Ashby |
| Etapas | Por job o plantilla. Cada etapa pertenece a un **tipo fijo** (Screening / Interview / Offer…) que alimenta reportes. La entrada y «Contratado» no se mueven | Greenhouse milestones, Teamtailor, Recruitee, Personio |
| Rechazo | Es un **estado con motivo de catálogo**, no una etapa. El retiro del candidato va aparte | Greenhouse `rejection_reason`, Lever `archived.reason`, Recruitee |
| Historial | Cada cambio de etapa queda registrado con usuario y fecha | Lever `stageChanges`, Personio `stage-transitions` |
| Fuente | Obligatoria por postulación | Greenhouse `source`, Lever `origin` |
| Scorecard | Por entrevistador y entrevista. Recomendación global en 4 puntos sin punto medio, más calificación por atributo | Greenhouse, Lever |
| Oferta | Versionada, con aprobación. Estados draft → approval → sent → signed/denied | Lever, Greenhouse |
| Aprobaciones | Tipos: abrir job, oferta. Grupos de aprobadores en secuencia o en paralelo | Greenhouse `approval_type` |
| Bolsa de talento | Prospectos sin job (Greenhouse `prospect`) u oportunidades sin anuncio (Lever) | — |
| Consentimiento | Vive en el modelo, con vencimiento (`dataProtection.store/contact.expiresAt`) | Lever |
| Anonimizar | Endpoint por campos | Greenhouse |

### 2.3 Lo indispensable

Todo ATS serio tiene:

- **Pipeline:** configurable por plantilla, con vista kanban y acciones masivas.
- **Página de empleo y formulario:**
  - página de empleo;
  - formulario con preguntas propias;
  - preguntas eliminatorias sí/no (Workable descalifica sin avisarle al candidato);
  - indexación en Google for Jobs.
- **Evaluación:**
  - scorecard o formulario de evaluación por etapa;
  - feedback del equipo con roles.
- **Comunicación:**
  - plantillas de correo por evento;
  - rechazo masivo;
  - sincronización de calendario.
- **Oferta y contratación:**
  - plantilla de oferta con aceptación electrónica;
  - «Contratado» crea al empleado.
- **Reportes base:** time to hire, time to fill, embudo por etapa, fuentes y aceptación de ofertas.
- **Privacidad:** consentimiento, retención con borrado o anonimización automática, y supresión a petición.

### 2.4 Diferenciadores

- **Entrevista estructurada a fondo:** kits por entrevista y atributos por job (Greenhouse).
- **Headcount real:** aprobación de plazas, banda salarial que se bloquea al aprobar y cadenas condicionales (Lever, Ashby).
- **Revisión ciega:**
  - modo anónimo por etapa (Teamtailor);
  - no ver el feedback ajeno antes de mandar el propio (Ashby).
- **WhatsApp nativo**, con disparadores por etapa:
  - Recruitee «WhatsApp Hiring», que es add-on;
  - Teamtailor.
- **IA auditada.** Greenhouse:
  - nunca rechaza ni avanza en automático;
  - pasa auditoría de sesgo mensual independiente;
  - se activa por job;
  - el candidato puede salirse.
- **Portal del candidato:** las etapas internas se muestran con etiquetas públicas (MyGreenhouse).
- **Suite integrada** (BambooHR, Personio, Factorial): el contratado entra al expediente sin recaptura.
  - Trampa documentada por Personio: un candidato interno duplica su perfil de empleado.

### 2.5 Empresa de 50 a 500 personas contra enterprise

Lo que cada proveedor pone en su plan de entrada frente al premium.

| Plan de entrada o medio (lo que usa una pyme) | Premium o enterprise |
|---|---|
| Página de empleo; publicación gratis en Indeed y LinkedIn | Varias marcas o divisiones |
| Pipeline por plantilla; preguntas eliminatorias | Requisición formal con headcount, presupuesto y cadenas condicionales |
| Scorecard simple | Kits por entrevista, pools de entrevistadores |
| Plantillas de correo; WhatsApp o SMS | CRM y secuencias de nurturing |
| Calendario y autoagenda | Agenda avanzada (paneles) |
| Oferta con firma; aprobación simple de oferta | BI, auditoría de IA, anonimización de CV, SSO |
| Paso automático al HRIS; 4 o 5 reportes base | Antifraude, AI interviewer |

**Tope típico de entrada: vacantes abiertas**, no empleados.

| Producto | Límite del plan de entrada |
|---|---|
| BambooHR | Core 5 / Pro 25 / Elite 50 vacantes abiertas |
| Recruitee | Start: 5 anuncios |
| Personio | Paquetes de 5, 25 o ilimitadas [2ª] |

**Precio.** Las suites cobran por empleado al mes; los ATS puros cotizan.

### 2.6 México y LatAm en concreto

| Producto | Qué hace | Lo relevante para nosotros |
|---|---|---|
| **Pandapé** (de Computrabajo) | ATS con integración directa a Computrabajo; multiposting a 18 fuentes; «Fast Apply» conversacional desde el celular | Rival natural en México |
| **Buk** | Multiposting, página «Trabaja con nosotros», IA para CV, psicometría (TestGorilla), carta oferta, alta con aprobación hacia nómina | Suite chilena fuerte en México; cobra por colaborador activo |
| **Runa** | ATS en **BETA** en México. Su fuerte es el agente de onboarding: alta en IMSS por IDSE, validando NSS, CURP y SBC, con aprobación humana | El puente a IMSS y nómina es el diferenciador local |
| **Humand** | Requisiciones con aprobación, IA, app para personal operativo sin correo | Dice tener México como mercado principal, con OXXO (proveedor) |
| **Emi** | Agentes de IA por WhatsApp para personal por hora: atraer, filtrar, agendar | Enterprise (Walmart, OXXO, FEMSA). Dice tener 1 de cada 10 contrataciones frontline (proveedor) |
| **Paradox** | Chat y SMS para contratación masiva | Workday lo compró por ~US$1,000M (agosto de 2025) |

**Distribución de vacantes en México**

| Canal | Cómo integrarse | Realista para nosotros |
|---|---|---|
| **Google for Jobs** | JSON-LD `JobPosting` + Indexing API. Gratis, en toda LatAm | **Sí, lo primero** |
| **Indeed** | Job Sync API como partner (unas 6 semanas). Desde el 31-03-2026 el feed de una sola fuente solo se ve patrocinado; que aplique en México está [NV] | Más adelante |
| **LinkedIn** | «Basic Jobs» por feed XML, requiere ser partner | Más adelante; poco útil para personal operativo |
| **OCC / Computrabajo / Bumeran** | Sin API pública. Manatal lo hace con el contrato del cliente; Computrabajo tiene su propio ATS | **No.** Botón de «copiar el anuncio» |
| **Facebook Jobs** | Cerrado fuera de EE. UU. | Enlace corto con vista previa para grupos de Facebook y WhatsApp |

**Cómo se recluta personal operativo**

- **WhatsApp:**
  - 58 % prefiere WhatsApp para el primer contacto (OCC, febrero de 2025, 2,155 personas).
  - 73 % de los reclutadores lo usa como canal principal (SherlockHR y Computrabajo).
- **Volumen y rotación:** alta rotación (34 % en manufactura según una fuente no oficial) y 25 % sale en los primeros 3
  meses.
- **Abandono:** 6 de cada 10 abandonan si postularse tarda más de 5 minutos o pide crear una cuenta (proveedor).
- **Ritmo:** filtro de 5 a 7 minutos, oferta el mismo día y los documentos se piden desde el principio.
- **Canales sin cifras [NV]:** el walk-in, la caseta de planta, los volantes y los referidos.

Fuentes de esta sección:
- https://idconline.mx/laboral/2025/02/21/cual-es-el-mejor-medio-de-contacto-para-reclutar-personal
- https://www.pandape.com/en/ats-smes/
- https://www.buk.mx/soluciones/reclutamiento-y-seleccion
- https://runahr.com/mx/agente-ia-de-onboarding/
- https://developers.google.com/search/docs/appearance/structured-data/job-posting
- https://docs.indeed.com/job-sync-api/faq

---

## 3. Qué exigen los estándares

### 3.1 Correcciones a lo que suele suponerse

| Lo que se suele suponer | Lo que es |
|---|---|
| ISO 30405:2016 | Ya se retiró. La vigente es la **ISO 30405:2023**, que añade anexos de IA, de protección de datos y de verificación de antecedentes |
| ISO 30414:2018 | La vigente es la **ISO 30414:2025**. Las métricas detalladas están en las ISO/TS 30407 (costo), 30411 (calidad) y 30430 (reclutamiento) |
| HR Open tiene entidades «Application» y «Offer» | No las tiene. Modela la postulación como vacante asociada con disposición (`AssociatedPositionOpening.dispositionStatus`) y la oferta como hitos fechados (`RecruitingAndStaffing.offeredOnDate`, `offerAcceptedDate`) |
| AI Act: el alto riesgo aplica en agosto de 2026 | El «Digital Omnibus» lo pospondría al **2-dic-2027**; no está confirmado en el DOUE |

### 3.2 Proceso: ISO 30405:2023 (GUÍA)

- **Fases:** sourcing, atracción, evaluación y contratación, que incluye la decisión y el pre-boarding.
- **Eje:** la descripción de puesto sostiene todo el proceso.
- **Comunicación:** a tiempo con **todo** aspirante, incluido al que se rechaza.
- **Mejora:** ciclo de revisión con métricas.
- **Ojo:** el texto completo es de pago. La estructura de cláusulas viene de un comentario de terceros [2ª].

Fuente: https://www.iso.org/standard/79488.html

**ISO 10667-1/-2** (prestación de servicios de evaluación). Cada evaluación registra:
- propósito;
- instrumento y versión;
- quién la aplicó;
- fecha.

Además, el resultado se usa solo para lo que se declaró.

### 3.3 Datos: HR Open Standards 4.x (DE-FACTO)

Tomado de la versión 4.3.0 en un espejo de terceros; la versión oficial vigente es la 4.5.

- **PositionOpening (vacante):**
  - estados `Active / Closed / Incomplete / OnHold`;
  - aprobación `InReview / Approved / NotApproved`, con historial;
  - `positionOpenQuantity`: N plazas por vacante.
- **PositionProfile (perfil):**
  - título, ubicación, nivel, jornada y turnos;
  - modalidad remota;
  - remuneración ofrecida;
  - competencias, educación y experiencia;
  - instrucciones de publicación por canal.
- **Candidate:**
  - `candidateSources{type, order}`;
  - `internalCandidateIndicator`;
  - `distributionGuidelines`, para no redistribuir a terceros.
- **Disposición:** código + código de motivo + fecha.
- **Hitos fechados del ciclo:**
  - aplicación, entrevistas, oferta, aceptación y rechazo;
  - contratación, primer día y periodo de prueba;
  - contrato.
- **Evaluación, verificación de antecedentes y entrevista por video** se modelan como **órdenes a proveedores externos**, no
  como etapas internas.

Fuente: https://github.com/mamift/LinqToXsdCore/tree/master/GeneratedSchemaLibraries/HR-XML/4.3.0%20FINAL

### 3.4 Publicación: schema.org JobPosting y Google (DE-FACTO)

**Propiedades:**
- Requeridas: `datePosted`, `description`, `hiringOrganization`, `jobLocation` (con `addressCountry`), `title`.
- Recomendadas: `baseSalary` (rango con unidad HOUR/DAY/WEEK/MONTH/YEAR), `employmentType` (FULL_TIME, PART_TIME,
  CONTRACTOR, TEMPORARY, INTERN, VOLUNTEER, PER_DIEM, OTHER), `identifier`, `validThrough`, `directApply`,
  `jobLocationType`, `applicantLocationRequirements`.

**Reglas:**
- `directApply` = postulación corta en la misma página, sin login.
- `TELECOMMUTE` solo para trabajo 100 % remoto.
- **Al cerrar la vacante**: quitar el markup o responder 404/410, y avisar a la Indexing API. Dejar vacantes vencidas
  puede causar una acción manual de Google.

**Feed XML de Indeed:** `referencenumber` único y estable, sin feeds parciales; Indeed lo refresca cada 6 h.

Fuentes:
- https://developers.google.com/search/docs/appearance/structured-data/job-posting
- https://docs.indeed.com/job-sync-xml/xml-feed

### 3.5 Ciencia de la selección (GUÍA)

Fuente: Sackett, Zhang, Berry y Lievens (2022), *J. Applied Psychology* 107(11),
https://doi.org/10.1037/apl0000994. Validez predictiva corregida:

| Procedimiento | ρ |
|---|---|
| **Entrevista estructurada** | **.42** (1.º lugar) |
| Prueba de conocimiento del puesto | .40 |
| Muestra de trabajo | .33 |
| Capacidad cognitiva | .31 (en disputa; además es la de mayor diferencia entre grupos) |
| **Entrevista no estructurada** | **.19** |
| Años de experiencia | .07 |

**Qué es una entrevista estructurada** (OPM y SHRM):
- mismas preguntas, en el mismo orden;
- preguntas ligadas al perfil del puesto;
- escala con anclas conductuales;
- calificación individual antes de ver la de otros.

**Equidad.** Uniform Guidelines (29 CFR 1607.4, REF EE. UU.): tasas de selección por grupo y **regla 4/5** por etapa, con
los datos demográficos resguardados y usados solo para medir el impacto adverso.

### 3.6 Métricas

| Métrica | Definición | Estándar |
|---|---|---|
| Time to fill | Requisición **aprobada** → candidato **acepta** la oferta | ISO/TS 30430 [2ª] |
| Cost per hire | (costos externos + internos) / contrataciones del periodo | ANSI/SHRM 06001.2012, ISO/TS 30407 |
| Quality of hire | Desempeño posterior contra la expectativa | ISO/TS 30411 |
| Candidatos calificados por puesto | Los que cumplen el perfil / total de aspirantes | ISO/TS 30430 |
| % de puestos cubiertos con internos | Internos / total | ISO 30414 |
| Time to hire, aceptación de oferta, fuente de contratación, conversión por etapa, NPS del candidato | Convención de la industria, **sin estándar**: la definición la documentamos nosotros | — |

### 3.7 Ley mexicana (LEY-MX)

**LFT**
- **Art. 3 y 133 fr. I:** prohíbe negar trabajo por origen, género, edad, discapacidad, salud, religión, estado civil,
  preferencia sexual, etc. Distinguir por las calificaciones que exige el puesto no es discriminar.
- **Art. 133 fr. XIV:** prohíbe exigir certificado de no embarazo.
- **Art. 133 fr. III:** prohíbe cobrar por admitir a alguien.

**SCJN sobre anuncios**
- **ADR 968/2010 y 1958/2020:** un anuncio con límite de edad, sexo o apariencia es ilícito. Se ordenó retirarlo y
  publicar la sentencia.
- **ADR 1956/2020:** la plataforma neutral no responde por el anuncio del empleador si su aviso legal lo advierte, pero no
  debe incitar a discriminar con sus campos.

**Carta de no antecedentes penales**
- La SCJN la declaró inconstitucional como requisito general, salvo en seguridad o con uso de armas (2020 y 2023).
- Junio de 2026: los antecedentes no impiden emplearse de forma automática.

**Buró laboral:** sin base legal; se considera discriminatorio. **Nunca compartir candidatos entre empresas.**

**LFPDPPP 2025** (DOF 20-mar-2025; la autoridad es la Secretaría Anticorrupción y Buen Gobierno, que sustituye al INAI)

| Art. | Qué dice | Qué implica para el módulo |
|---|---|---|
| 7 | Consentimiento tácito con aviso de privacidad; es revocable | Registrar el consentimiento y su revocación |
| 8 | Datos sensibles (salud, origen, religión…): consentimiento **expreso y por escrito** | Firma aparte |
| 10, 24 | Al terminar la finalidad: **bloqueo → supresión** | Retención configurable por empresa |
| 11 | Una finalidad nueva exige consentimiento nuevo | **Guardar el CV para futuras vacantes** necesita su propio consentimiento |
| 15–16 | El aviso de privacidad se muestra al recabar los datos | Aviso por empresa en el formulario |
| 21–34 | Derechos ARCO; respuesta en máximo 20 días (si son hábiles está por verificar) | Flujo ARCO para candidatos |
| **26 fr. II** | Oposición a un tratamiento **automatizado sin intervención humana** que evalúe el rendimiento profesional | Ningún rechazo automático sin revisión humana |

Fuente del texto: https://www.diputados.gob.mx/LeyesBiblio/pdf/LFPDPPP.pdf

**Contratación**
- **Contrato (LFT art. 25):** CURP y RFC de las partes, tipo de relación y periodo de prueba, servicios, lugar, jornada,
  salario, día de pago, capacitación, descansos y vacaciones, beneficiarios.
- **Periodo de prueba:**
  - hasta 30 días;
  - hasta 180 para dirección o especialistas;
  - por escrito;
  - no se repite.
  - El artículo que fija las duraciones está en duda: 39-A según la mayoría, 39-B según algunas fuentes.
- **Alta en el IMSS** (LSS art. 15 fr. I):
  - plazo de **5 días hábiles**;
  - multa de 20 a 350 UMA;
  - se hace por IDSE con certificado digital.
- **Infonavit:** retener desde que se recibe el aviso de retención.

### 3.8 NMX-R-025-SCFI-2015: Igualdad Laboral y No Discriminación (CERT-MX)

Requisito 3, §5.3.3.2.2: **crítico**, sin él no hay certificación. Pide:

1. Vacantes en **lenguaje incluyente**, sin expresiones discriminatorias.
2. **Declaración explícita** que prohíbe pedir certificados de no embarazo y de VIH.
3. **Catálogo de puestos y tabulador** con rango mínimo y máximo por nivel.
4. Perfiles de puesto, **formatos de entrevista estructurada** y exámenes libres de sesgo.

**Relacionados:**
- req. 8: vacantes internas, para ascenso con igualdad;
- req. 11: lenguaje incluyente en toda comunicación;
- req. 13: accesibilidad.

**Evidencia:** puede tener a lo sumo 12 meses.

Fuente: http://www.economia-nmx.gob.mx/normas/nmx/2010/nmx-r-025-scfi-2015.pdf

### 3.9 IA en la selección (REF)

**AI Act, Anexo III 4(a)**
- Es de **alto riesgo** la IA que filtra solicitudes o evalúa candidatos.
- La excepción del art. 6(3) cubre tareas procedimentales o preparatorias (redactar, resumir, agendar). **Nunca aplica si
  hay perfilado**: un ranking o un puntaje de candidatos queda dentro.
- Para el implementador (art. 26) exige:
  - logs por al menos 6 meses;
  - supervisión humana;
  - avisar a las personas.

**Otras referencias**
- **NYC Local Law 144:** auditoría de sesgo anual. Su aplicación se calificó de ineficaz en diciembre de 2025.
- **México:** solo iniciativas, nada publicado en el DOF. Lo vigente es el art. 26 fr. II de la LFPDPPP.

---

## 4. Requisitos derivados

Cada uno con su fuente.

| # | Requisito | Fuente | Fuerza |
|---|---|---|---|
| R1 | Persona separada de postulación (candidato × vacante) | HR Open; consenso de APIs | DE-FACTO |
| R2 | Vacante con estados (activa, en pausa, cerrada) y N plazas | HR Open `statusCode`, `positionOpenQuantity` | DE-FACTO |
| R3 | Perfil de puesto como base del anuncio y de la evaluación | ISO 30405; NMX §5.3.3.2.2 | GUÍA / CERT-MX |
| R4 | Rango salarial del tabulador en la vacante, con unidad | NMX §5.3.3.2.2; Google `baseSalary` | CERT-MX / DE-FACTO |
| R5 | Revisión de lenguaje incluyente antes de publicar | NMX §5.3.3.2.2 y §5.3.3.4.5; SCJN ADR 1958/2020 | CERT-MX |
| R6 | Declaración fija de no discriminación y de no pedir certificados de no embarazo ni VIH | LFT 133 fr. XIV; NMX | LEY-MX / CERT-MX |
| R7 | Formulario **sin** campos discriminatorios (edad, sexo, estado civil, foto, salud) por diseño | LFT 133 fr. I; LFPDPPP art. 12; SCJN ADR 1956/2020 | LEY-MX |
| R8 | Página pública por vacante con JSON-LD válido; al cerrar, 410 y aviso a la Indexing API | Google JobPosting | DE-FACTO |
| R9 | Postulación corta, sin cuenta, desde el celular | Google `directApply`; práctica en México | DE-FACTO |
| R10 | Aviso de privacidad por empresa, con su versión guardada junto al consentimiento | LFPDPPP 15–16 | LEY-MX |
| R11 | Consentimientos separados y revocables: el proceso actual, la bolsa de talento, los datos sensibles | LFPDPPP 7, 8, 11 | LEY-MX |
| R12 | Retención configurable por empresa: bloqueo → supresión automática | LFPDPPP 10, 24 | LEY-MX |
| R13 | Flujo ARCO para candidatos (20 días), con exportación de notas y scorecards | LFPDPPP 21–34 | LEY-MX |
| R14 | Fuente obligatoria por postulación; marca de candidato interno o externo | HR Open; ISO 30414 | DE-FACTO / GUÍA |
| R15 | Etapas configurables con un **tipo fijo**; entrada y «Contratado» fijas | Consenso del mercado; UGESP 1607.4(C) | DE-FACTO / REF |
| R16 | Rechazo y retiro como disposición con motivo de catálogo y fecha | HR Open `dispositionStatus` | DE-FACTO |
| R17 | Timestamps inmutables de cada hito (aprobada, publicada, aplicó, cada etapa, oferta, aceptación, contratación, inicio) | HR Open `RecruitingAndStaffing`; ISO/TS 30430 | DE-FACTO / GUÍA |
| R18 | Aviso al candidato en cada cambio de estado, incluido el rechazo | ISO 30405 | GUÍA |
| R19 | Kits de entrevista estructurada: preguntas del perfil, orden fijo, escala con anclas, calificación independiente | Sackett 2022; OPM; NMX | GUÍA / CERT-MX |
| R20 | Toda decisión con una persona responsable y su motivo; **nada automático** | LFPDPPP 26 fr. II; ISO 30405 | LEY-MX |
| R21 | Métricas con definición estándar: time to fill, cost per hire, conversión por etapa, fuente | ISO/TS 30430, 30407; ANSI/SHRM | GUÍA |
| R22 | Bitácora de quién ve o exporta un expediente y de cada decisión | ISO 10667; patrón `RecordAudit` | GUÍA |
| R23 | Vacantes internas además de las externas | NMX req. 8 | CERT-MX |
| R24 | Si hay IA que puntúa: alto riesgo, con logs, supervisión, aviso y auditoría de sesgo. O limitar la IA a redactar y resumir | AI Act Anexo III, 6(3), 26 | REF |
| R25 | Autodeclaración demográfica voluntaria, aparte, invisible para quien evalúa, solo en agregado con mínimo por grupo | UGESP 1607.4(B); LFPDPPP 8 | REF / LEY-MX |
| R26 | Paquete de evidencia para la NMX (anuncios, declaración, catálogo, formatos), por 12 meses | NMX §5.3.3 | CERT-MX |

---

## 5. Cómo encaja en Humetria

La búsqueda en el código no encontró nada de reclutamiento: el módulo empieza de cero.

### 5.1 Lo que se reusa tal cual, por contrato público

| Necesidad | Pieza existente |
|---|---|
| Centro de trabajo de la vacante | `Tenancy\Contracts\WorkCenters` |
| Nivel o categoría del puesto | `Organization\Contracts\JobGrades` (`findOrCreate`) |
| Hiring manager y cadena de jefes | `Organization\Contracts\ReportingLines` |
| Plantilla actual contra la vacante | `Organization\Contracts\Headcount` |
| Detectar candidato interno | `Organization\Contracts\Roster` (`idsByEmail`) |
| Marca en la página de empleo | `CompanyBranding`, `CompanyLogo` |
| WhatsApp a un teléfono que no es empleado | `Messaging\Contracts\WhatsAppGateway` y `ChannelConsent`, que van por teléfono y no por empleado |
| Cuota de archivos (CV) | `Billing\Contracts\StorageGuard` |
| Encender el módulo por empresa | `Tenancy\Contracts\CompanyModules` |
| Bitácora de decisiones y exportaciones | `App\Actions\RecordAudit` |
| Protección del formulario público | `App\Http\Middleware\RejectCrossSiteRequests` (kernel) |

### 5.2 Lo que se copia como patrón, porque es interno de otro módulo

- **Formulario público:**
  - el canal de denuncias (`complaints-public.php`);
  - honeypot (`GuardPublicSubmission`);
  - throttle por dirección (`AddressKey`);
  - boleto firmado en lugar de CSRF.
- **Aprobador de requisición u oferta:** el `Approver` de Leave (unas 20 líneas sobre `ReportingLines`).
- **Archivos:** `EvidenceStore` / `DisclosureFiles` (disco privado y descarga solo por stream). Hoy no acepta DOCX.

### 5.3 Lo que falta en otros módulos (cambios fuera de Reclutamiento)

1. **No existe un contrato para crear un empleado desde otro módulo.**
   - `CreateEmployee` es interno.
   - `EmployeeData` usa enums internos (`Gender`, `StaffGroup`), así que Reclutamiento ni siquiera puede armar el DTO sin
     romper `ArchitectureTest`.
   - Hace falta un contrato tipo `Organization\Contracts\Hires` con un DTO público.
   - Contratar **reserva un asiento** y puede fallar si el plan está lleno. Eso es bueno: el error llega en el momento de
     contratar.
2. **El empleado no tiene CURP, RFC ni NSS**; hoy solo hay RFC de la empresa. El contrato (LFT 25) y el alta en el IMSS
   los requieren. Ver la decisión D2.
3. **Compensation no expone el salario por nivel.** Hace falta un contrato de lectura (`GradeSalaries`) para el rango de
   la vacante y de la oferta. Compensation solo está en algunos planes, así que el rango debe ser opcional.
4. **No hay liga entre usuario y empleado.**
   - Leave aprueba con *empleados* desde el portal.
   - Una requisición la aprueba un *miembro del panel*.
   - Eso define quién puede aprobar. Ver D4.
5. **Plantillas de WhatsApp nuevas:**
   - pasan por el `TemplateRegistry` de Messaging;
   - requieren aprobación de Meta (categoría UTILITY);
   - necesitan nuevos tipos en `InvitationReference`;
   - consumen la cuota de WhatsApp del plan.
6. **Attendance no tiene un contrato para asignar el horario** de una persona recién contratada. Queda sin horario hasta
   que RH lo ponga.

### 5.4 Lo que se obtiene gratis al contratar por la vía real

Al crear el empleado se dispara `EmployeeCreated`:

- Leave otorga los periodos de vacaciones (`GrantOnHire`).
- Disclosure y Telework le piden firmar las políticas vigentes.
- `WorkerInvitations::send` le manda su enlace al portal `/me`.

### 5.5 Lo que exige la casa a todo módulo nuevo

- **Registro del módulo:**
  - un caso en el enum `Module` y en `ModuleRoutes`;
  - permisos en `PermissionCatalog`, con «revisar candidatos» como sensible;
  - un rol plantilla «Reclutamiento»;
  - en qué plan entra (`config/billing.php`).
- **Humi:**
  - un contrato público de conteos (vacantes abiertas, postulaciones por etapa; nunca personas);
  - su lector en `Assistant/Support/Readers`;
  - `docs/normas/reclutamiento/criterios.md`;
  - `ModuleCoverageTest` falla sin esto.
- **Rutas públicas:**
  - la página de empleo va en `IndexablePages` y `SsrPages`, con SSR y su test;
  - el formulario va en la lista de `RouteSecurityTest`, con su razón.
- **Privacidad:**
  - los candidatos son datos **identificados**, no anónimos;
  - las props que ve un entrevistador no deben traer lo que no le toca;
  - la grabación de sesión debe ocultar estas pantallas (`UNRECORDED`).
  - Si se hacen la autodeclaración demográfica o la encuesta de experiencia del candidato, sí aplica el invariante de
    anonimato: tablas sin llave hacia la persona y mínimo por grupo (`GroupMinimums`).
- **Pruebas:** toda lista se pagina en el servidor y toda página lleva su prueba de navegador.

---

## 6. Propuesta de alcance, para discutir

Basada en lo que usan las empresas de 50 a 500 personas (§2.5), en lo que exige la ley (§3.7) y en lo que ya tenemos
(§5).

| Entra en la primera versión | Después | Fuera |
|---|---|---|
| Vacante con perfil de puesto, nivel, centro, N plazas y rango del tabulador (R2–R4) | Requisición formal con aprobación de headcount (D4) | Integración por API con OCC o Computrabajo |
| Revisión de lenguaje incluyente y declaración fija (R5–R6) | Feed de Indeed Job Sync / LinkedIn Basic Jobs | Buró laboral o compartir candidatos entre empresas |
| Página de empleo por empresa con JobPosting, enlace para WhatsApp y botón «copiar a OCC» (R8) | Autoagenda con calendario | IA que puntúe o rankee personas (D3) |
| Postulación desde el celular sin cuenta, con aviso de privacidad y consentimientos (R9–R11) | Bolsa de talento con su consentimiento | Psicometría propia: se integra a un proveedor si acaso |
| Pipeline por plantilla con etapas tipificadas, kanban, motivos de rechazo (R14–R16) | Autodeclaración demográfica y regla 4/5 (R25) | |
| Kits de entrevista estructurada y scorecards (R19) | Encuesta de experiencia del candidato | |
| WhatsApp y correo por etapa, incluido el rechazo (R18) | Paquete de evidencia de la NMX (R26) | |
| Oferta con aceptación, y «Contratado» crea al empleado por `Hires` (D2) | Expediente de ingreso, contrato y alta en el IMSS (D2) | |
| Retención, bloqueo y supresión; flujo ARCO (R12–R13) | | |
| Métricas base con definición ISO (R21), bitácora (R22), Humi | | |

---

## 7. Decisiones que faltan

1. **D1. ¿Para quién es primero: personal operativo o puestos de oficina?**
   - Operativo: volumen, WhatsApp, sin CV, preguntas eliminatorias y entrevista el mismo día.
   - Oficina: CV, varias entrevistas y scorecards.
   - El hueco de mercado está en el operativo con WhatsApp para pymes.
   - **Decidido (Victor, 2026-11-26): oficina primero**, porque ahí estarán los primeros clientes. El operativo (volumen,
     WhatsApp) queda para después.
2. **D2. ¿Dónde termina la entrega del contratado?**
   - (a) Solo crea al empleado.
   - (b) Además arma el expediente de ingreso con checklist de documentos y el contrato del art. 25.
   - (c) Además el alta en el IMSS.
   - (b) obliga a guardar CURP, RFC y NSS en el empleado. (c) es integrarse a IDSE: otro proyecto.
   - **Decidido (Victor, 2026-11-26): (a) y (b) entran; (c) queda fuera.** Se crea al empleado y se arma el expediente
     de ingreso con contrato del art. 25, así que el empleado gana CURP, RFC y NSS. El alta en el IMSS la sigue haciendo
     la nómina del cliente.
3. **D3. ¿Qué hace la IA?** Redactar el anuncio, revisar el lenguaje incluyente y resumir el CV caen en la excepción del
   AI Act. Puntuar o rankear candidatos es alto riesgo y choca con la LFPDPPP 26 fr. II. *Recomendación: solo tareas de
   apoyo, nunca puntuar personas.*
   - **Decidido (Victor, 2026-11-26): (a) y (b).**
     - La IA es una función opcional que se usa solo si se quiere: «Analizar vacante», «Áreas de oportunidad», redactar,
       revisar lenguaje. Humi la sugiere de forma proactiva, pero no hace todo el trabajo ni es obligatoria.
     - Además califica a los candidatos como **punto de partida**; la decisión es de RH con sus entrevistas.
     - Obligaciones que trae (b), por R20 y R24:
       - nunca rechaza ni avanza sola;
       - el candidato lo sabe por el aviso de privacidad y puede oponerse (LFPDPPP 26 fr. II);
       - se puede apagar por empresa y por vacante;
       - queda en la bitácora;
       - no ve datos que no vienen al caso (nombre, foto, edad, sexo).
     - El CV y los datos del candidato van por `AiAccess` (sin datos personales y sin mandar el texto a PostHog), no por
       la conversación de Humi.
     - **Forma (decidido):** criterio por criterio contra los requisitos del perfil del puesto, cada uno con Cumple /
       Parcial / No cumple / Sin dato y la cita del CV que lo respalda, más un resumen «Cumple N de M». Sin porcentaje
       opaco.
4. **D4. ¿La vacante necesita aprobación antes de publicarse?** En el mercado la requisición formal es premium. Si sí:
   ¿la aprueba el dueño o RH (miembros del panel), o el jefe del área (empleado, hoy sin liga con un usuario)?
   *Recomendación: en la primera versión la abre RH sin aprobación; la aprobación de la oferta va en un paso opcional.*
   - **Decidido (Victor, 2026-11-26): ambos caminos.**
     - El jefe que necesita la plaza la pide con una requisición que pasa por aprobación.
     - RH puede abrir una vacante directo, sin aprobación, porque eso es lo que pasa en la práctica.
     - En los dos casos la vacante registra cómo nació, para que el time to fill tenga su punto de partida.
     - **El jefe no tiene cuenta en el panel: lo hace desde su portal `/me`.**
       - No todos: RH habilita a mano, desde el panel, a las personas que pueden pedir plazas y evaluar candidatos.
       - Para ver datos de candidatos el portal pide seguridad extra: la prueba reciente de WorkerAccess (llave o
         passkey), y todo queda en la bitácora.
       - Implica construir en el portal la requisición, la ficha del candidato y el scorecard, limitados a sus vacantes.
5. **D5. ¿En qué plan entra?** El mercado limita por vacantes abiertas, no por empleados. Ejemplo: Jornada incluye 3
   vacantes abiertas; Integral, ilimitadas.
   - **Decidido (Victor, 2026-11-26): en todos los planes, sin límite de vacantes.**
     - Otro PR, aún no en `main` a esta fecha, quita el plan Enterprise: Integral pasa a ser el plan máximo, con lo que
       tenía Enterprise.
     - Reclutamiento se agrega a los planes que queden.
   - **Dominio propio para la página de vacantes (decidido, Victor, 2026-11-26).** Ejemplo: `empleos.empresa.com`.
     - Solo la página pública de vacantes y el formulario de postulación viven en el dominio de la empresa. El panel y
       el portal siguen en Humetria.
     - Entra en el alcance de este documento, pero **se hace como trabajo aparte**: su propio paso, con validación
       dedicada y su propio PR. Toca:
       - Cloudflare for SaaS: servicio nuevo, requiere aprobación;
       - reconocer al tenant por dominio;
       - CSP y Traefik/Dokploy;
       - la pantalla para conectar y verificar el dominio.
     - Mientras tanto, la página vive en `humetria.com/empleos/{empresa}` con la marca de la empresa.
6. **D6. ¿Vendemos el cumplimiento de la NMX-R-025 como argumento?** Encaja con la familia de cumplimiento (NOM-035 ya
   vive ahí), pero obliga a cuidar R5, R6, R19 y R26 desde el principio.
   - **Decidido (Victor, 2026-11-26): sí.** El módulo se ofrece como apoyo al requisito crítico de reclutamiento de la
     NMX-R-025 e incluye el paquete de evidencia de 12 meses (R26).
     - En la primera versión: R5, R6, R19 y R26.
     - Sus criterios van en `docs/normas/nmx-r-025/criterios.md`, con el texto de referencia.
     - Ningún texto promete la certificación: apoya el requisito, no lo garantiza.
7. **D7. ¿Cuánto tiempo se guarda el CV de quien no fue contratado?** La ley no fija un plazo: lo decide cada empresa en
   su aviso de privacidad. *Recomendación: lo fija la empresa, 6 meses por omisión, y la bolsa de talento solo con
   consentimiento aparte.*
   - **Decidido (Victor, 2026-11-26): 6 meses por omisión, modificable por la empresa.**
     - Al vencer, el candidato se bloquea y luego se borra solo.
     - Los contratados pasan al expediente y no se borran.
     - *Mi propuesta, por confirmar:* la bolsa de talento solo con consentimiento aparte, con su propio plazo
       (2 años por omisión, modificable) y aviso para renovar antes de vencer.

## 8. Pendientes de verificar

- Texto completo de la ISO 30405:2023 y de las ISO/TS 30407, 30411 y 30430: son de pago.
- Si los 20 días del art. 31 de la LFPDPPP son hábiles, y si ya se publicó su reglamento.
- El artículo exacto de la duración del periodo de prueba: 39-A o 39-B.
- La fecha formal del Digital Omnibus del AI Act.
- Si la regla de feed de una sola fuente de Indeed aplica en México.
- La guía de CONAPRED para empleadores (https://sindis.conapred.gob.mx/wp-content/uploads/2018/09/GuiaParaEmpleadores.pdf),
  sin revisar.

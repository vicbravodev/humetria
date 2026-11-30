# Encuestas personalizadas: cómo lo resuelven los grandes y qué conviene para Humetria

Fecha: 2026-11-28 · Estado: investigación (nada construido) · Autor: investigación asistida

**Objetivo.** Diseñar un módulo de «encuestas personalizadas» para que una empresa arme su propia encuesta sobre
cualquier tema, la lance a su gente por los canales que tenga activos (correo, WhatsApp, avisos push y portal
`/me/{slug}`) y vea resultados sencillos, sin romper el invariante de anonimato de Humetria.

**Cómo leer este documento.**
- Cada afirmación lleva su fuente (URL). Si algo no se pudo verificar en una fuente leída, se marca **sin verificar**.
- En las tablas: ✓ = lo confirma una fuente leída; ✗ = no aparece en la lista oficial que se leyó; ~ = se puede lograr
  con otro tipo o con un ajuste, o es probable pero no se verificó; ? = no se encontró información.
- Las secciones 8 y 9 son **inferencia y recomendación**, no datos de los proveedores.

---

## 1. Tipos de reactivo

### 1.1 Tabla comparativa (constructores generales)

| Tipo de reactivo | Typeform | Google Forms | Microsoft Forms | SurveyMonkey | Jotform | Tally | Qualtrics | Fillout | ¿Núcleo? |
|---|---|---|---|---|---|---|---|---|---|
| Opción única | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | **Sí** |
| Opción múltiple (casillas) | ~ | ✓ | ~ | ✓ | ✓ | ✓ | ~ | ✓ | **Sí** |
| Desplegable | ✓ | ✓ | ? | ✓ | ✓ | ✓ | ✓ | ✓ | Casi |
| Escala lineal / de opinión (1–5, 1–10) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | **Sí** |
| Calificación con íconos (estrellas) | ✓ | ✓ | ~ (tipo Rating) | ✓ | ✓ | ✓ | ? | ✓ | Casi |
| Matriz / cuadrícula / Likert de varias filas | ✓ | ✓ | ✓ | ✓ | ✓ (Input Table) | ✓ | ✓ | ✓ | **Sí** |
| NPS (0–10, recomendación) | ✓ | ✗ (~ escala 0–10) | ✓ | ✓ | ✗ | ✓ | ✓ | ✗ (~ escala) | 5 de 8 |
| Ranking (ordenar) | ✓ | ✗ | ✓ | ✓ | ✗ | ✓ | ✓ | ✓ | 6 de 8 |
| Texto corto | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | **Sí** |
| Texto largo / párrafo | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | **Sí** |
| Número | ✓ | ✗ (~ validación) | ~ | ~ | ✓ | ✓ | ~ | ✓ | 4 de 8 |
| Fecha | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | **Sí** |
| Hora | ✗ | ✓ | ? | ✓ | ✓ | ✓ | ? | ✓ | — |
| Sí / No | ✓ | ~ (opción única) | ~ | ~ | ~ | ~ | ~ | ✓ (Switch) | Se arma con opción única |
| Carga de archivo | ✓ | ✓ (exige cuenta Google) | ? | ✓ | ✓ | ✓ | ✓ | ✓ | Casi |
| Imagen como opción | ✓ | ✗ | ? | ✓ | ? | ? | ? | ✓ | — |
| Deslizador (slider) | ✗ | ✗ | ? | ✓ | ✗ | ✗ | ✓ | ✓ | — |
| Firma | ✓ | ✗ | ? | ✗ | ✓ | ✓ | ✓ (add-on) | ✓ | — |
| Bloque informativo (texto sin respuesta) | ✓ (statement) | ~ (título/descripción de sección) | ? | ? | ✓ (Header/Paragraph) | ✓ | ✓ (Text/Graphic) | ✓ (Heading) | Casi |
| Exóticos (suma constante, mapa de calor, click map, A/B, pago, voz, ubicación) | pago | — | — | click map, A/B | pago | pago | muchos | voz, ubicación, pago | No |

Fuentes:
- Typeform, tipos aceptados por su API de creación de formularios (`short_text`, `long_text`, `multiple_choice`,
  `dropdown`, `opinion_scale`, `rating`, `nps`, `matrix`, `ranking`, `number`, `date`, `yes_no`, `file_upload`,
  `picture_choice`, `statement`, `signature`, `payment`, etc.): https://www.typeform.com/developers/create/reference/create-form/
  (la página de ayuda https://help.typeform.com/hc/en-us/articles/360051789692 respondió 403; no se leyó).
  Que `multiple_choice` permita varias respuestas: **sin verificar** en la fuente leída (de ahí el ~).
- Google Forms, los 12 tipos: https://support.google.com/docs/answer/7322334
- Microsoft Forms: Choice, Text, Rating, Date y, en «More question types», Ranking, Likert y NPS:
  https://support.microsoft.com/office/4ffb64cc-7d5d-402f-b82e-b1d49418fd9d ·
  NPS: https://techcommunity.microsoft.com/blog/microsoftformsblog/nps®-question-is-available-in-microsoft-forms/267448
- SurveyMonkey, 23 tipos (selección, calificación, texto, formularios, otros):
  https://help.surveymonkey.com/en/surveymonkey/create/question-types/
- Jotform (Quick, Basic y Survey Elements): https://www.jotform.com/help/46-quick-overview-of-form-fields/
- Tally (bloques de entrada, incluye CSAT, NPS, ranking, matriz): https://tally.so/help/input-blocks
- Qualtrics (30 tipos; algunos son add-on): https://www.qualtrics.com/support/survey-platform/survey-module/editing-questions/question-types-guide/question-types-overview/
- Fillout (51 tipos): https://www.fillout.com/help/question-types.md

### 1.2 Herramientas de encuestas de empleados (contraste)

Las plataformas de RH ofrecen **menos** tipos, a propósito:

- **Lattice (pulso):** su ayuda dice que en el pulso no se pueden agregar preguntas de comentario ni de opción múltiple
  (solo escala); su página comercial dice que sí hay opción múltiple, Likert y abiertas. **Hay contradicción**; manda la
  ayuda, que es más específica. Además limita el pulso a 1–5 preguntas que rotan.
  https://help.lattice.com/hc/en-us/articles/360060330574 · https://lattice.com/platform/engagement/pulse-surveys
- **Officevibe (Workleap):** opción múltiple, escala deslizante y abiertas; ~5 preguntas por semana por persona.
  https://workleap.com/features/pulse-survey · https://help.workleap.com/en/articles/11072281-workleap-officevibe-surveys-and-feedback-faq
- **15Five:** el «Pulse» es una sola calificación 1–5 dentro del Check-in y **no es anónimo** (lo ve quien ve el
  Check-in). https://success.15five.com/hc/en-us/articles/38569823451547
- **Culture Amp:** sus reportes de texto (temas y sentimiento) solo existen para ciertos tipos de encuesta; las
  encuestas giran alrededor de la escala de acuerdo y comentarios. https://support.cultureamp.com/en/articles/7048702-text-analytics-in-reports

**Lectura:** el núcleo que comparten todos es **opción única, opción múltiple, escala, matriz/Likert, texto corto, texto
largo y fecha**. Las herramientas de empleados se quedan aún más cortas: escala de acuerdo + comentario + alguna opción.

---

## 2. Experiencia del constructor (builder)

| Patrón | Quién lo usa | Fuente |
|---|---|---|
| **Documento editable** (escribes en el lienzo, `/` para insertar bloques, arrastras con `⋮⋮`) | Tally | https://tally.so/help/create-a-form |
| **Lista de tarjetas en línea** (cada pregunta se edita en su lugar; menú de la tarjeta para duplicar o borrar) | Google Forms | https://support.google.com/docs/answer/2839737 · https://support.google.com/docs/answer/141062 |
| **Lista + panel lateral de ajustes** (eliges la pregunta y la lógica se configura en el panel derecho) | Typeform | https://help.typeform.com/hc/en-us/articles/360029116392-What-is-Logic- (vía resultado de búsqueda; la página dio 403) |
| **Dos diseños del mismo formulario**: «Classic» (todo en una página o varias) y «Cards» (una pregunta por pantalla, con bienvenida y barra de progreso) | Jotform | https://www.jotform.com/help/494-cards-or-classic-which-one-should-i-use/ |

Hallazgos:

- **Una pregunta por pantalla vs. página larga.** Jotform recomienda tarjetas para formularios cortos (contacto,
  encuestas) y clásico para largos; afirma hasta 36 % más de completado con una a la vez, pero es **dato de proveedor sin
  base publicada** (https://www.jotform.com/blog/one-at-a-time-question-on-survey-form/). El estudio académico de
  Mavletova y Couper en celulares encontró que **desplazarse** dio una tasa de respuesta ligeramente mayor, menos
  abandono y menos tiempo que paginar (https://cts.hse.ru/data/2014/04/03/1275940820/Mavletova_Couper_Mobile_7-th_MESS_Workshop_2013.pdf).
  SurveyMonkey: el número de preguntas no afecta el completado en celular, pero hay un punto en que desplazarse sí lo
  afecta más que pasar de página (https://www.surveymonkey.com/curiosity/optimize-mobile-surveys/). Conclusión: **no
  hay evidencia fuerte a favor de «una por pantalla»**; lo sensato es páginas cortas (una pregunta o un grupo pequeño).
- **Vista previa:** Typeform, Microsoft Forms y Google Forms la ofrecen y recomiendan recorrer cada rama de lógica en
  ella antes de publicar (fuentes en §3). En los demás no se verificó.
- **Secciones/páginas:** Google Forms usa secciones y la lógica salta **a secciones**, no a preguntas
  (https://support.google.com/docs/answer/141062). Tally maneja páginas y la lógica salta entre ellas
  (https://tally.so/help/conditional-form-logic).
- **Duplicar:** pregunta, sección y formulario completo. En Typeform, duplicar grupos deja la lógica y las referencias
  apuntando al original (fuente comunitaria: https://community.typeform.com/questions/1242). Duplicar un formulario
  copia preguntas, lógica y diseño sin respuestas (tutorial de terceros, sin verificar oficialmente).
- **Plantillas y banco de preguntas:**
  - SurveyMonkey tiene un **Question Bank** de cientos de preguntas redactadas y «certificadas» por sus metodólogos;
    algunas se pueden ajustar sin perder la certificación; Enterprise permite un banco propio de la organización.
    https://help.surveymonkey.com/en/surveymonkey/create/question-bank/ · https://help.surveymonkey.com/surveymonkey/teams/custom-question-bank/
  - Google Forms permite **importar preguntas** de otro formulario propio o compartido.
    https://workspaceupdates.googleblog.com/2019/07/import-questions-forms.html
  - Qualtrics permite traer preguntas de su biblioteca o de encuestas pasadas (vía resumen de búsqueda de su guía de tipos).
  - Lattice: banco de preguntas para el pulso, con preguntas por omisión o propias. https://help.lattice.com/hc/en-us/articles/360060330574
- **Cambiar el tipo de una pregunta:** Tally tiene «Turn into» (https://tally.so/changelog). Ojo: en Typeform cambiar el
  tipo de una pregunta con respuestas **borra esas respuestas** (ver §7).

---

## 3. Lógica

| Capacidad | Google Forms | Microsoft Forms | Typeform | Tally | Qualtrics |
|---|---|---|---|---|---|
| Obligatoria | ~ | ~ | ~ | ✓ | ~ |
| Salto por respuesta | A sección, solo desde opción única y desplegable | A pregunta posterior o al final; **solo hacia adelante** | Ramificación; no puede mandar hacia atrás a una pregunta no vista | Saltar a página, mostrar/ocultar bloques, volver obligatoria, calcular, redirigir | Lógica de salto, visualización y ramificación |
| Validaciones de texto/número | ~ | ? | ? | ? | ✓ |
| Aleatorizar opciones | ? | ? | ? | ? | ✓ |

Fuentes: Google https://support.google.com/docs/answer/141062 · Microsoft
https://support.microsoft.com/office/use-branching-logic-in-microsoft-forms-16634fda-eddb-44da-856d-6a8213f0d8bb ·
Typeform https://community.typeform.com/questions/800 y https://help.typeform.com/hc/en-us/articles/360029116392-What-is-Logic- ·
Tally https://tally.so/help/conditional-form-logic · Qualtrics
https://www.qualtrics.com/support/survey-platform/survey-module/testing-and-editing-an-active-survey/

**Patrón que se repite:** Google y Microsoft ofrecen **un solo tipo de regla**: «según la respuesta a esta pregunta de
opción, ve a tal sección / al final», **solo hacia adelante**, sin lógica compuesta (Y/O) ni cálculos en las fuentes
leídas. Opinión (no dato): eso basta para la mayoría de las encuestas internas. Typeform y Microsoft documentan
que saltar hacia atrás rompe la experiencia.

**Mínimo útil:** obligatoria/opcional por pregunta; mostrar u ocultar una pregunta/sección según la respuesta de una
pregunta de opción anterior; validación de rango en números. Aleatorizar opciones es útil para listas largas, no
indispensable.

---

## 4. Resultados

- **Resumen por pregunta con gráfica automática según el tipo.** Google Forms: pestaña Resumen con gráficas, Pregunta e
  Individual; descarga CSV o envío a Sheets (https://support.google.com/docs/answer/139706). Microsoft Forms: conteo y
  gráfica por pregunta, ícono de «Insights» cuando detecta algo, abrir en Excel, enlace de resumen compartible
  (https://support.microsoft.com/office/check-and-share-your-form-results-02859424-341d-406f-b32a-9a0fbaf357af).
  Para preguntas abiertas, Microsoft solo **lista** las respuestas.
- **Gráfica por tipo (patrón común):** opción única/múltiple → barras con % y conteo; escala/estrellas → distribución
  y promedio ponderado (SurveyMonkey calcula el promedio ponderado de estrellas,
  https://help.surveymonkey.com/en/surveymonkey/create/question-types/); ranking → posición promedio por opción
  (SurveyMonkey); NPS → % promotores − % detractores, de −100 a +100 (Microsoft, enlace del blog en §1).
- **Filtros/segmentación:** en las plataformas de empleados se filtra por **demografía** que viene del archivo de
  personas (área, antigüedad calculada desde la fecha de ingreso, etc.); Culture Amp exige elegir esas demografías
  **antes** del lanzamiento y sugiere diseñar opciones de autorreporte con al menos 5 personas esperadas por opción.
  https://support.cultureamp.com/en/articles/7048369-choose-demographics-before-survey-launch ·
  https://support.cultureamp.com/en/articles/7048570-including-self-reporting-demographics-in-a-survey
- **Texto abierto con IA:** Culture Amp etiqueta cada comentario con uno de ~28 temas y un sentimiento
  (positivo/negativo/neutral), desde 2025 con LLM; genera resúmenes por pregunta con «comentarios representativos» y
  compara comentarios de los grupos con mejor y peor puntaje; recomienda usar el resumen como guía y leer los
  comentarios. https://support.cultureamp.com/en/articles/7048702-text-analytics-in-reports ·
  https://updates.cultureamp.com/132939-comment-topic-and-sentiment-upgrade ·
  https://support.cultureamp.com/en/articles/8540095-ai-comment-summaries-in-engagement-results
- **Nubes de palabras:** no se encontró evidencia de que las plataformas de empleados estudiadas las usen; la
  tendencia documentada es temas + sentimiento + resumen con IA.
- **Exportación:** CSV en todos; Culture Amp: toda exportación respeta el mínimo de comentarios y muestra «n/a» en grupos
  debajo del mínimo. https://support.cultureamp.com/en/articles/7048386-confidentiality-protections-in-reporting
- **Tiempo real y tasa de respuesta:** los constructores generales muestran respuestas al instante. Las plataformas de
  empleados separan la **tasa de participación** (visible durante la encuesta) de los **resultados** (protegidos por
  mínimos). Humetria ya hace esto en Engagement: resultados solo con la encuesta cerrada.

---

## 5. Anonimato y confidencialidad (encuestas de empleados)

### 5.1 Tres modos

| Modo | Qué significa | Quién lo usa por omisión |
|---|---|---|
| **Anónimo** | La respuesta no se liga a ningún identificador | Lattice dice que el pulso es siempre anónimo; Officevibe agrega sin identificar |
| **Confidencial** | La plataforma sí sabe quién contestó (para cortar por área, antigüedad), pero RH nunca ve respuestas individuales | Culture Amp, Qualtrics (lo recomienda), 15Five |
| **Identificado** | RH ve quién contestó qué | 15Five Pulse (en el Check-in), formularios operativos |

Fuentes: Qualtrics recomienda confidencial sobre anónimo para poder cruzar con sistemas de RH
(https://www.qualtrics.com/experience-management/employee/engagement-anonymous-vs-confidential-surveys/); con los
ajustes por omisión una encuesta de Qualtrics es confidencial, no anónima, salvo que se active «Anonymize Responses»
(guía de IRB, https://community.pepperdine.edu/irb/content/qualtricsguidancedocument020126.pdf); 15Five: las
respuestas de engagement son confidenciales y están ligadas a la cuenta
(https://success.15five.com/hc/en-us/articles/8359259684507); Culture Amp: confidencial, no anónimo
(https://support.cultureamp.com/en/articles/7048386-confidentiality-protections-in-reporting); Lattice
(https://help.lattice.com/hc/en-us/articles/360061207493).

Humetria ya es **más estricta** que todos: sus respuestas anónimas viven en tablas sin llave hacia la persona (modelo
de amenaza: RH y la aplicación). Eso es un diferenciador, no algo que relajar.

### 5.2 Mínimos por grupo (valores verificados)

| Producto | Mínimo por omisión | Rango | Comentarios | Fuente |
|---|---|---|---|---|
| Lattice | 5 | 3–10 | Cuenta personas que enviaron la encuesta, no quienes comentaron | https://help.lattice.com/en-us/articles/16541513-choosing-strong-or-basic-anonymity-protection-in-engagement-surveys |
| Qualtrics EX | 5 (datos y comentarios) | configurable por organización | igual | https://qualtrics.com/support/employee-experience/creating-ee-project/dashboards-tab/dashboard-management/dashboard-settings/anonymity-ee/ |
| Viva Glint (Microsoft) | 5 | configurable | **10** (y 10 respuestas totales antes de poder buscar comentarios) | https://learn.microsoft.com/en-us/viva/glint/setup/viva-glint-survey-privacy |
| 15Five | 5 | se puede bajar a 3 o 4; **no se cambia a media campaña** | ? | https://success.15five.com/hc/en-us/articles/360057859811 |
| Culture Amp | **no publica un número por omisión** | configurable | mínimo de comentarios aparte, cuenta personas; muchas empresas lo ponen igual o más alto | https://support.cultureamp.com/en/articles/7048386-confidentiality-protections-in-reporting |
| Humetria (Engagement hoy) | 5 (empresa, 1–50, congelado al lanzar) | — | 10 | `app/Modules/Engagement/README.md` |

**Protección contra la resta (supresión complementaria):** Lattice («strong»), Culture Amp («Strong») y Qualtrics
(«enhanced») ocultan también el siguiente grupo más chico para que no se pueda deducir el oculto restando del total.
Humetria ya lo hace en Engagement.

### 5.3 Cómo se lo comunican a la persona

- Culture Amp muestra los ajustes de confidencialidad en la **pantalla de bienvenida** de la encuesta y **no se pueden
  cambiar después de lanzar** (fuente de 5.2).
- 15Five: el umbral se fija antes del lanzamiento (fuente de 5.2).
- Lattice advierte que un umbral bajo (3 o 4) puede hacer que la gente no conteste con honestidad (fuente de 5.2).
- **Contraejemplos al congelamiento:** Lattice permite editar el umbral con la encuesta activa o ya cerrada
  (https://help.lattice.com/hc/en-us/articles/24133460418071), y en Viva Glint un cambio de umbral afecta encuestas
  activas y cerradas (https://learn.microsoft.com/en-us/viva/glint/setup/manage-confidentiality-thresholds). Congelar
  es una elección (la de Culture Amp, 15Five y Humetria), no un patrón universal.
- Guías generales: etiquetar honestamente la encuesta como anónima o confidencial y explicar qué significa
  (https://www.surveymonkey.com/learn/employee-feedback/anonymous-employee-surveys/).

### 5.4 Riesgo del texto abierto

- El estilo de escritura identifica a la persona cuando quien lee conoce al equipo, sobre todo en grupos pequeños
  (solicitudes de patente citadas en la búsqueda, p. ej. https://image-ppubs.uspto.gov/dirsearch-public/print/downloadPdf/10360404).
- Según TechTarget, un líder de producto de Qualtrics dijo que hay empresas que suben el umbral de comentarios a 30–50
  personas y que Qualtrics probó reescribir comentarios con IA para borrar el estilo
  (https://www.techtarget.com/news/Generative-AI-could-make-employee-surveys-truly-anonymous/850462/). Es una cita en
  prensa, **no documentación**.
- Glint pone 10 para comentarios contra 5 para escalas (fuente de 5.2).
- **Carga de archivos, fotos, ubicación, firma, «escribe tu número de empleado»** rompen el anonimato por diseño.

---

## 6. Distribución y campañas

- **Canales en plataformas de empleados:**
  - Culture Amp: correo, kiosco, Slack, Teams y enlace directo; mensajes de invitación y recordatorios editables;
    recordatorios solo a quien no ha contestado; si se activa Slack/Teams, todo sale por ahí.
    https://support.cultureamp.com/en/collections/8939529-communications ·
    https://support.cultureamp.com/en/articles/7048411-schedule-additional-survey-reminder-emails
  - Qualtrics EX: correo, **SMS de un solo sentido con enlace** (costo por mensaje; sin teléfono no se envía), Teams
    (requiere la app instalada y el usuario en metadatos) y Slack (sin botón «atrás»).
    https://qualtrics.com/support/employee-experience/creating-ee-project/messages-tab/sms-distributions-ex ·
    https://www.qualtrics.com/support/employee-experience/creating-ee-project/messages-tab/microsoft-teams-distributions/ ·
    https://www.qualtrics.com/support/integrations/slack-integration/
  - Lattice: Slack, Teams y/o correo para el pulso. https://help.lattice.com/en-us/articles/16541621-a-list-of-notifications-for-pulse-surveys
  - Officevibe: el pulso llega como mensaje directo de Slack/Teams (reseña de terceros; https://www.paycor.com/resource-center/articles/best-employee-pulse-survey-tools/).
- **Fechas:** Culture Amp pide revisar fechas de lanzamiento, recordatorio y cierre; lanzar ya o programar; zona horaria
  de la cuenta (https://support.cultureamp.com/en/articles/9267681-technical-survey-review-checklist).
- **Recurrencia:** Lattice semanal, quincenal o mensual con 1–5 preguntas rotativas; Officevibe semanal (recomendado),
  quincenal, mensual o trimestral; Culture Amp aconseja preguntar solo tan seguido como pueda haber un cambio real
  (https://www.cultureamp.com/blog/best-practices-for-using-employee-engagement-pulse-surveys/).
- **Audiencias:** se arman desde el archivo de personas (área, ubicación, antigüedad).
- **WhatsApp / personal operativo:** no se encontró dato publicado de tasa de respuesta por WhatsApp en México. Lo que
  hay: un estudio de Workplace (Meta) con México en la muestra, sin desglose por país
  (https://tech.facebook.com/engineering/2022/1/frontline-workers/); Speakap reporta que 53 % del personal operativo usa
  apps de mensajería para el trabajo hasta seis veces al día (cifra global,
  https://www.tweaktown.com/pressrelease/12269/frontline-workers-frequently-turn-unapproved-messaging-apps-work-related-communications-unbeknownst-hr/index.html);
  proveedores afirman mayor respuesta por WhatsApp que por correo **sin datos verificables**
  (https://www.puresurvey.co.za/solutions/whatsapp.html). **La apuesta por WhatsApp en Humetria descansa en el
  contexto del producto (ya en producción en `Messaging`), no en una estadística.**

---

## 7. Versionado: editar una encuesta ya lanzada

| Producto | Qué pasa | Fuente |
|---|---|---|
| Qualtrics | Seguro: corregir texto, agregar preguntas, agregar opciones **al final**, reordenar, cambiar lógica. Peligroso (borra o altera datos): cambiar el tipo, cambiar validaciones u obligatoriedad, **borrar preguntas u opciones**, reordenar opciones con copiar/pegar. Recomienda nunca borrar: ocultar. Guarda **versiones** automáticas y permite restaurar. | https://www.qualtrics.com/support/survey-platform/survey-module/testing-and-editing-an-active-survey/ |
| SurveyMonkey | Con respuestas, la edición se limita: se puede agregar preguntas, corregir texto, agregar/ocultar opciones; **no se puede borrar una opción que ya tiene respuestas**. Para cambios grandes, sugiere copiar la encuesta. | https://help.surveymonkey.com/en/surveymonkey/manage/editing-live-surveys/ |
| Typeform | Advierte antes de borrar preguntas u opciones con respuestas; **cambiar el tipo de pregunta borra sus respuestas** y lo borrado no se recupera; las advertencias no siempre aparecen (reportes de usuarios). | https://help.typeform.com/hc/en-us/articles/360057454351 (403; contenido vía búsqueda) · https://community.typeform.com/questions/5357 |
| Google Forms | Las respuestas existentes se conservan y los cambios aplican a nuevos respondentes; cambiar la redacción hace difícil comparar. Qué pasa con una opción renombrada en el resumen: **sin verificar** (no hay documento oficial). | https://www.lilachbullock.com/how-to-edit-a-google-form/ (terceros) |
| Microsoft Forms | No se encontró documentación oficial; fuentes de terceros dicen que los cambios aplican a respuestas futuras. **Sin verificar.** | — |
| Culture Amp / 15Five | Los ajustes de confidencialidad y el umbral **no cambian después de lanzar**. | fuentes de §5 |
| Lattice / Viva Glint | Al revés: el umbral se puede cambiar con la encuesta activa o cerrada. | fuentes de §5.3 |

**Patrón:** los constructores generales aceptan ediciones «aditivas» y cosméticas y cuidan (o prohíben) las destructivas. El camino más
simple y seguro para una herramienta de RH es **congelar al lanzar y duplicar para cambiar**.

---

## 8. Qué evita complejidad innecesaria (inferencia)

No se encontraron estadísticas públicas de uso por función. Lo siguiente se **deduce de la tabla de §1 y de §3**: si
Google Forms y Microsoft Forms —gratuitos y de uso muy extendido (opinión, sin cifra)— no lo tienen y aun así cubren la mayoría de los casos, puede
esperar.

- **Puede esperar:** ranking (Google no lo tiene), slider, firma, imagen como opción, pago, A/B, mapas de calor, suma
  constante, lógica compuesta Y/O, cálculos y variables, saltos hacia atrás, «piping» (citar una respuesta en otra
  pregunta), temas visuales personalizados, editor de diseño libre, encuestas «siempre abiertas».
- **Herramientas de empleados lo confirman:** Lattice limita el pulso a escalas y 1–5 preguntas; 15Five usa una sola
  calificación; Officevibe usa tres tipos.
- **Lo que sí usan todos:** opción única y múltiple, escala, matriz/Likert, texto corto y largo, fecha, obligatoria,
  saltos simples hacia adelante, vista previa, duplicar, resumen por pregunta, exportación.

---

## 9. Recomendaciones para Humetria

Restricciones del repositorio que estas recomendaciones respetan (de `CLAUDE.md` y `Engagement/README.md`): no hay SMS;
WhatsApp solo por `Messaging`; push sin contenido por `Notifications`; la encuesta **nunca avanza sola** y trata de
«usted»; respuestas anónimas en tablas sin llave hacia la persona, UUID v4 y sin hora; mínimo por grupo de la empresa
congelado al lanzar; comentarios con mínimo 10; resultados de encuestas anónimas solo con la encuesta cerrada; nunca
«siempre abierta»; Humi debe enterarse del módulo; toda lista paginada.

### 9.1 La decisión principal para Victor: ¿anónima, identificada o ambas?

«Cualquier tema» incluye dos mundos distintos:

- **Opinión** (¿cómo te fue con la capacitación?, ¿qué opinas del comedor?): debe ser **anónima**, con el mismo motor de
  privacidad de Engagement.
- **Operativa** (talla de uniforme, confirmar asistencia al evento, elegir turno de vacaciones): el punto es **saber
  quién** contestó; anónima no sirve.

**Recomendación:** dos modos, elegidos al crear y **congelados al lanzar**, mostrados en la pantalla de bienvenida
(patrón Culture Amp):

1. **Anónima (por omisión):** tablas sin llave, mínimo por grupo, comentarios desde 10, resultados al cierre, sin
   carga de archivos ni preguntas que pidan datos personales (el builder no las ofrece en este modo).
2. **Identificada:** la persona ve «Sus respuestas llevan su nombre y RH las puede ver». Resultados por persona,
   exportación con nombre, resultados en vivo. **Choca con una regla vigente:** `CLAUDE.md` exige que toda página de RH
   pruebe que sus props no traen respuestas individuales, y que ninguna respuesta de encuesta vaya a logs ni a la
   bitácora. La identificada necesitaría una excepción explícita, como la Guía I: solo roles autorizados, ver y
   exportar quedan en la bitácora (sin el contenido), y su propio test de privacidad que pruebe que la anónima sigue
   sin llaves. Es decisión de Victor (pregunta 1).

No ofrecer «confidencial» en v1: es un tercer modo que confunde y Humetria ya resuelve los cortes con la instantánea
gruesa de Engagement.

Ejemplo: «Encuesta de comedor» → anónima. «Talla de playera para el aniversario» → identificada.

### 9.2 V1 (lo mínimo sólido)

**Reactivos (8):** opción única, opción múltiple (con «Otra» opcional solo en identificada), escala de 1 a 5 con
etiquetas en los extremos (incluye el uso Likert), matriz Likert (varias afirmaciones con la misma escala), índice de
recomendación 0–10 (el nombre que ya usa Humetria para el NPS; en anónima el índice solo se calcula desde 30
respondentes, el piso de `ENGAGEMENT_MIN_TREND`, y debajo se muestra solo la distribución), texto corto, texto largo, sí/no. En identificada,
además: número y fecha. Bloque de texto informativo para instrucciones.
Ejemplo: «Del 1 al 5, ¿qué tan útil le pareció la capacitación de seguridad?»; matriz: «El horario me acomoda / El
transporte es puntual / La comida es suficiente» con Totalmente en desacuerdo…Totalmente de acuerdo.

**Builder:** lista de tarjetas con edición en línea (patrón Google Forms, que suponemos familiar para RH; opinión), con
reordenar, duplicar pregunta, obligatoria sí/no, secciones (páginas) y **vista previa en celular**. Plantillas
iniciales hechas por Humetria (5–8: capacitación, evento, comedor, transporte, salida de personal, bienvenida a los 30
días) y «duplicar encuesta». Sin banco de preguntas propio en v1: «duplicar» y «plantillas» cubren la reutilización.

**Lógica:** una sola regla: «mostrar esta sección solo si en la pregunta X (opción única o sí/no) respondió Y». Solo
hacia adelante. En anónima, **el mínimo por grupo se aplica por pregunta después del salto**: si solo 3 personas vieron
la sección condicional, esa sección no muestra resultados.

**Experiencia de quien contesta:** páginas cortas (una pregunta o un grupo pequeño), botón **«Siguiente»** explícito
(nunca avanza al tocar una opción, a diferencia de Typeform), barra de progreso, se puede volver atrás, guardar y seguir
solo en identificada. Funciona en el portal `/me/{slug}` y por enlace de un solo uso.

**Distribución:**
- Audiencia: toda la empresa, o por centro de trabajo y área (lo que ya existe en `Organization`/`Tenancy`).
- Canales: los que la empresa tiene activos y la persona tiene disponibles — correo (desde `Notifications/` del
  módulo), WhatsApp por `Messaging` (una plantilla genérica con el enlace; el texto de la encuesta nunca va en la
  plantilla; qué categoría le asigna Meta a una invitación a encuesta —utilidad o marketing— está sin verificar), aviso push sin contenido por `Notifications` y tarjeta en el portal.
- Fechas de apertura y cierre obligatorias; extender el cierre sí, reabrir no.
- Recordatorios automáticos solo a quien no ha contestado (p. ej. a la mitad del periodo y 24 h antes del cierre).
- Tasa de participación en vivo, con la misma granularidad que Engagement muestra hoy en anónima (no se revisó a
  fondo cuál es; confirmar antes de diseñar).

**Resultados:**
- Resumen por pregunta con gráfica según tipo: barras horizontales con % para opción y sí/no; distribución apilada +
  % favorable (4–5) para escala y matriz; índice de recomendación con promotores/pasivos/detractores; texto: en anónima
  solo desde 10 respondentes en el grupo y con el resumen de IA que ya existe en Engagement (con su filtro de
  acoso/violencia); en identificada, lista paginada. Hoy el resumen vive dentro de `Engagement` y el único contrato público visto es
  `EngagementStanding`: reusarlo exigiría exponer un contrato nuevo (o moverlo a un módulo compartido).
- Un corte a la vez (centro, área, antigüedad) con supresión complementaria, igual que Engagement.
- Exportación CSV: en anónima, solo agregados por pregunta; en identificada, por persona.
- Humi: lector con conteos y estados (encuestas abiertas, participación, si llegó al mínimo), nunca respuestas.

**Versionado:** borrador editable libremente; **lanzada = congelada** (preguntas, opciones, modo y mínimo). Solo se
permite extender el cierre y corregir el texto libre de bienvenida; la parte de esa pantalla que dice el modo y el
mínimo la genera el sistema y queda congelada. Para cambiar algo más: «Duplicar como borrador». Es la
regla más simple, coincide con el congelamiento de `min_group` y evita los problemas documentados en Typeform y
Qualtrics (respuestas borradas al cambiar tipo u opciones).

### 9.3 Después de la v1

- Ranking, carga de archivo (solo identificada), desplegable para listas largas, hora.
- Encuestas recurrentes (mensual/trimestral, como el pulso; nunca «siempre abierta» en anónima).
- Banco de preguntas de la empresa («guardar pregunta para reutilizar»).
- Lógica compuesta (Y/O) y saltos desde opción múltiple.
- Aleatorizar opciones.
- Temas y sentimiento por comentario (estilo Culture Amp) y comparación entre grupos.
- Kiosco en el centro de trabajo (reusar el patrón de checadores) para quien no tiene celular.
- Comparar dos olas de la misma encuesta (exige que la estructura sea idéntica: otra razón para congelar).

### 9.4 No hacer

- SMS, Slack o Teams (no son el canal del personal operativo en México y Humetria no tiene SMS).
- Avance automático al tocar una opción.
- Resultados en vivo de encuestas anónimas, o enlaces «siempre abiertos».
- Editar preguntas u opciones de una encuesta lanzada.
- Carga de archivos, firma, ubicación o «escriba su número de empleado» en modo anónimo.
- Bajar el mínimo de comentarios de 10.

### 9.5 Preguntas abiertas para Victor

1. ¿Dos modos (anónima / identificada) o solo anónima en v1? Recomendación: los dos, aceptando para la identificada la
   excepción tipo Guía I descrita en §9.1 (roles autorizados, bitácora, tests propios).
2. ¿El módulo es nuevo (`Surveys`) o una «encuesta personalizada» dentro de `Engagement`? Recomendación: módulo nuevo
   que reuse los contratos públicos (mínimos de grupo, resumen de comentarios por contrato), porque la identificada no
   cabe en la promesa de Engagement.
3. ¿En qué plan entra (`CompanyModules`) y con qué límite de encuestas activas?
4. ¿Plantillas iniciales: cuáles 5–8?
5. ¿El jefe ve resultados de su equipo (como en Engagement) o solo RH en v1? Recomendación: solo RH en v1.

---

## Puntos sin verificar

- Lista oficial completa de tipos en la ayuda de Typeform (403); se usó la referencia de su API.
- Si `multiple_choice` de Typeform y «Choice» de Microsoft permiten varias respuestas, y si Microsoft Forms tiene
  desplegable y carga de archivo (no aparecen en las fuentes leídas).
- Qué hacen Google Forms y Microsoft Forms con respuestas viejas al renombrar o borrar una opción (no hay documento
  oficial).
- Mínimo por omisión de Culture Amp (no lo publica).
- Tasa de respuesta por WhatsApp en México (no se encontró dato).
- Categoría de Meta para una plantilla de WhatsApp que invita a una encuesta.
- Detalles de vista previa y panel lateral de Typeform (su ayuda respondió 403).

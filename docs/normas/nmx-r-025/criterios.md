# Criterios de apoyo a la NMX-R-025-SCFI-2015 (requisito de reclutamiento) en Humetría

Versión 1 (propuesta) · 28 de noviembre de 2026 · Norma base: NMX-R-025-SCFI-2015, Igualdad Laboral y No Discriminación,
requisito 3 (numeral 5.3.3.2.2) y requisitos 8, 11 y 13.

Este documento explica **cómo apoya Humetría el requisito de reclutamiento de la NMX-R-025 y por qué**. La norma es
voluntaria: una empresa la cumple ante un organismo que la audita. Humetría **apoya** el requisito y arma la evidencia
para su revisión; ningún texto de la plataforma promete que la empresa pase la auditoría (C-08). **Manda** sobre
cualquier otro documento del repositorio en cuanto a la interpretación: si el código o un diseño lo contradicen, se
corrige el código o el diseño, o se actualiza este documento con su justificación. Lo que exige la ley (LFT y LFPDPPP)
vive en [`../reclutamiento/criterios.md`](../reclutamiento/criterios.md).

Cada criterio marca su origen en el título:

- **Norma**: lo pide la NMX-R-025, resumido en [`texto-de-referencia.md`](texto-de-referencia.md).
- **Nuestro**: es una decisión de Humetría donde la norma calla o hay que elegir cómo apoyarla.
- **Norma + Nuestro**: el requisito es de la norma y la forma de apoyarlo es nuestra; el criterio separa una de otra.

Fuente (ver [`fuentes/`](fuentes/README.md)):

- **[NMX]** NMX-R-025-SCFI-2015. <http://www.economia-nmx.gob.mx/normas/nmx/2010/nmx-r-025-scfi-2015.pdf>

**Cómo se cita.** El texto literal de la norma aún no se copió (**pendiente de verificar**). «Qué pide la norma» resume
lo que recoge la investigación del módulo (`docs/superpowers/specs/2026-11-26-recruitment-research.md`, §3.8); ninguna
frase va entre comillas como si fuera la norma.

---

## A. El anuncio

### C-01. Vacantes en lenguaje incluyente, sin expresiones discriminatorias · Norma + Nuestro

**Qué hacemos.** «Analizar vacante» revisa el título, la descripción y los requisitos, y marca cada frase que pide una
edad, un sexo, una apariencia o un estado civil, con su motivo y, cuando la hay, una alternativa. Al publicar, si alguna sigue en el
texto, lo avisa sin impedirlo: la decisión es de RH. El paquete de evidencia guarda lo que marcó la revisión junto a
cada anuncio.

**Qué pide la norma.** Que las vacantes se redacten en lenguaje incluyente y sin expresiones discriminatorias [NMX,
numeral 5.3.3.2.2, punto 1], y que el lenguaje incluyente se use en toda comunicación [NMX, requisito 11].

**Lo que es nuestro.** Avisar en lugar de bloquear: una frase marcada puede ser un requisito real del puesto, y quien lo
sabe es RH. La revisión con IA es opcional; sin ella, el anuncio sale sin revisión marcada.

**Prueba obligatoria.** `tests/Feature/Recruitment/AiSupportTest.php`: «warns, without blocking, on publishing a vacancy
whose flagged phrases are still in it» y «flags short discriminatory phrases of whole words, and warns for them on
publishing».

### C-02. Declaración explícita: nunca certificado de no embarazo ni prueba de VIH · Norma

**Qué hacemos.** Todo anuncio termina con la declaración de no discriminación de la empresa, que por omisión dice que
nunca pide certificado de no embarazo ni prueba de VIH. Sale en la página de la vacante, en «Copiar anuncio» y en el
paquete de evidencia (`declaracion.txt` y cada anuncio).

**Qué pide la norma.** Una declaración explícita que prohíbe pedir certificados de no embarazo y de VIH [NMX, numeral
5.3.3.2.2, punto 2].

**Prueba obligatoria.** `tests/Feature/Recruitment/CareersPageTest.php`: «the page shows the non-discrimination
statement and the salary range».

### C-03. Catálogo de puestos y rango salarial por nivel · Norma + Nuestro

**Qué hacemos.** Ninguna vacante se publica sin su rango salarial. Si la empresa tiene Compensación, el rango se
propone con lo que el tabulador paga a su nivel y RH decide si lo usa. El paquete de evidencia lleva el catálogo de
puestos por categoría y nivel (`puestos.csv`), con el salario diario vigente del tabulador cuando lo hay.

**Qué pide la norma.** Un catálogo de puestos y un tabulador con rango mínimo y máximo por nivel [NMX, numeral
5.3.3.2.2, punto 3].

**Lo que es nuestro.** El tabulador de Compensación guarda un salario diario por nivel, no un mínimo y un máximo; el
rango vive en cada vacante. El catálogo se exporta tal como está: si la empresa necesita el rango por nivel, lo
documenta aparte.

**Prueba obligatoria.** `tests/Feature/Recruitment/VacanciesTest.php`: «a vacancy cannot open without at least one
required criterion and a salary range» y «the range is prefilled from GradeSalaries when Compensation is on and editable
when it is off».

---

## B. La entrevista y la evaluación

### C-04. Entrevista estructurada: mismas preguntas, mismo orden, escala con anclas · Norma + Nuestro

**Qué hacemos.** Cada etapa de entrevista de una vacante tiene su kit: preguntas ligadas a un requisito del perfil, en
un orden fijo, cada una con una escala de 1 a 4 y sus anclas. Cada persona que entrevista manda su propia calificación,
y sus notas no las ve otro entrevistador. El kit queda fijo en cuanto llega la primera calificación.

**Qué pide la norma.** Perfiles de puesto y formatos de entrevista estructurada [NMX, numeral 5.3.3.2.2, punto 4].

**Lo que es nuestro.** La forma del formato: mismas preguntas en el mismo orden, ligadas al perfil, con escala de anclas
conductuales y calificación individual, como la describen la OPM y la SHRM (investigación §3.5). La escala de 4 puntos
sin punto medio sigue al mercado (investigación §2.2).

**Prueba obligatoria.** `tests/Feature/Recruitment/InterviewsTest.php`: «saves the kit of an interview stage in its
order, each question with the four anchors it starts with» y «locks the kit of a stage once a scorecard against it was
sent, and the editor says so».

### C-05. Evaluación libre de sesgo: criterio por criterio, con la cita del CV · Norma + Nuestro

**Qué hacemos.** Si la empresa usa la IA para leer un CV, lo hace contra los requisitos del perfil, uno por uno: Cumple,
Parcial, No cumple o Sin dato, cada veredicto con la cita textual del CV que lo respalda; un veredicto sin cita queda
como Sin dato. Lo que llega al modelo va sin nombre, correo, teléfono, CURP, fecha de nacimiento ni edad. No hay
porcentaje ni orden de candidatos.

**Qué pide la norma.** Exámenes libres de sesgo [NMX, numeral 5.3.3.2.2, punto 4].

**Lo que es nuestro.** Qué cuenta como «libre de sesgo» en una lectura con IA: sin datos que no vienen al caso, con
evidencia visible y sin número opaco (diseño, decisión D3).

**Prueba obligatoria.** `tests/Feature/Recruitment/AiSupportTest.php`: «sends the assessor the CV without the name,
email, phone, CURP, birth date or age, and the criteria by number» y «turns a verdict without a quote into no_data,
whatever it says».

### C-06. Vacantes internas, para ascender con igualdad · Norma

**Qué hacemos.** Una vacante puede ser para gente de fuera, para la de la empresa o para ambas. Las internas y las de
ambas salen en el portal de cada persona trabajadora («Vacantes internas»), que se postula con un clic.

**Qué pide la norma.** Que las vacantes se difundan también dentro de la empresa, para el ascenso con igualdad [NMX,
requisito 8].

**Prueba obligatoria.** `tests/Feature/Recruitment/InternalVacanciesTest.php`: «lists internal and both, never
external-only».

---

## C. La evidencia

### C-07. Paquete de evidencia de 12 meses · Norma + Nuestro

**Qué hacemos.** En «Métricas», «Descargar evidencia NMX-R-025» baja un ZIP del periodo elegido (los últimos 12 meses,
el año en curso, el anterior o el trimestre; ninguno pasa de 12 meses):

- `anuncios/`: cada vacante publicada en el periodo, con su fecha de publicación y su texto vigente al descargar (una
  vacante abierta se puede editar y no se guarda cada versión), su rango y lo que marcó su revisión;
- `declaracion.txt`: la declaración de no discriminación;
- `puestos.csv`: el catálogo de puestos, con el tabulador si la empresa tiene Compensación;
- `kits/`: los kits de entrevista de esas vacantes;
- `procedimiento.md`: las etapas del proceso de la empresa y sus ajustes (retención, aviso de rechazo, ARCO, bolsa de
  talento).

No lleva ningún dato de candidatos. Lo baja quien administra vacantes, porque lleva los kits y el tabulador, y cada
descarga queda en la bitácora con su periodo.

**Qué pide la norma.** La evidencia del requisito puede tener a lo sumo 12 meses (investigación §3.8; **pendiente de
verificar** desde cuándo se cuentan).

**Lo que es nuestro.** Qué entra en el paquete y que el centro y el área de «Métricas» no lo acoten: la norma mira el
reclutamiento de la empresa entera.

**Prueba obligatoria.** `tests/Feature/Recruitment/EvidencePackTest.php`: «the pack has every section for a 12-month
window», «only vacancies published in the window», «no candidate data inside» y «audited».

### C-08. Apoyo, no garantía: Humetría no audita la norma · Nuestro

**Qué hacemos.** Humetría se ofrece como apoyo al requisito de reclutamiento. El paquete se llama «evidencia para su
revisión», y ningún texto dice que la empresa cumple la norma o que la pasará. La norma pide además otros requisitos
(entre ellos la accesibilidad, requisito 13) que Humetría no cubre.

**Por qué.** La decisión es del organismo que audita, con toda la evidencia de la empresa y no solo la del
reclutamiento. Prometerla sería engañar a quien la compra.

**Prueba obligatoria.** `tests/Feature/Recruitment/EvidencePackTest.php`: «the pack has every section for a 12-month
window».

---

## Historial

- **2026-11-28 · v1 (propuesta).** Primera versión, con lo que recoge la investigación del módulo (§3.8) y la decisión D6
  del diseño. Sin cotejar con el texto oficial de la norma (ver [`fuentes/`](fuentes/README.md)).

# Criterios de aplicación del reclutamiento (LFT y LFPDPPP) en Humetría

Versión 1 (propuesta) · 28 de noviembre de 2026 · Leyes base: Ley Federal del Trabajo (arts. 3, 25, 39-A a 39-D y 133) y Ley
Federal de Protección de Datos Personales en Posesión de los Particulares publicada en el DOF el 20-03-2025.

Este documento explica **cómo aplica Humetría la ley al reclutar y por qué**: la vacante, la postulación, los datos del
candidato, la IA de apoyo y la oferta. Cada criterio dice qué hace la plataforma, qué dice la ley y de dónde sale la
decisión. **Manda** sobre cualquier otro documento del repositorio en cuanto a la interpretación: si el código o un
diseño lo contradicen, se corrige el código o el diseño, o se actualiza este documento con su justificación. El
requisito de reclutamiento de la NMX-R-025 tiene su propio documento: [`../nmx-r-025/criterios.md`](../nmx-r-025/criterios.md).

Cada criterio marca su origen en el título:

- **Ley**: lo dice la LFT o la LFPDPPP.
- **Nuestro**: es una decisión de Humetría donde la ley calla o hay que elegir cómo aplicarla. Nunca se presenta en
  pantalla como texto de la ley.
- **Ley + Nuestro**: la obligación es de la ley y la forma de cumplirla es nuestra; el criterio separa una de otra.

Fuentes (ver [`fuentes/`](fuentes/README.md)):

- **[LFT]** Ley Federal del Trabajo, PDF de la Cámara de Diputados. <https://www.diputados.gob.mx/LeyesBiblio/pdf/LFT.pdf>
- **[LFPDPPP]** Ley Federal de Protección de Datos Personales en Posesión de los Particulares, DOF 20-03-2025. La
  autoridad es la Secretaría Anticorrupción y Buen Gobierno, que sustituye al INAI.
  <https://www.diputados.gob.mx/LeyesBiblio/pdf/LFPDPPP.pdf>
- **[SCJN]** Amparos directos en revisión 968/2010, 1956/2020 y 1958/2020, como los resume la investigación del módulo.

**Cómo se citan.** «Qué dice la ley» **resume** el artículo con nuestras palabras y nombra su fuente; ninguna frase va
entre comillas como si fuera la ley. El 2026-12-03 se cotejaron con el texto oficial los artículos de la LFPDPPP y los
39-A a 39-D de la LFT (extractos en [`fuentes/`](fuentes/README.md)). Los arts. 3, 25 y 133 de la LFT siguen
**pendientes de verificar**, y estas dudas siguen abiertas:

- qué plazo de prescripción fija la duración del bloqueo de un candidato; hoy son 30 días (C-07);
- si ya se publicó el reglamento de la LFPDPPP 2025 (C-09);
- que la oferta acepta periodo de prueba en contratos que la ley no lo prevé (C-12);
- el texto de las sentencias de la SCJN, que no se descargó (C-01, C-02).

Las firmas de abogados, los blogs y la prensa no se usan como fuente.

---

## A. La vacante y la postulación

### C-01. Ninguna vacante excluye por origen, género, edad, salud o estado civil · Ley

**Qué hacemos.** «Analizar vacante» marca las frases de un anuncio que piden una edad, un sexo, una apariencia o un
estado civil, con su motivo, y al publicar avisa si siguen en el texto (no lo impide: decide RH). Todo anuncio termina
con la declaración de no discriminación de la empresa (C-03). Pedir lo que el puesto exige (una licencia, un oficio, años
de experiencia) no se marca.

**Qué dice la ley.** La LFT prohíbe negar el trabajo por origen, género, edad, discapacidad, salud, religión, estado
civil o preferencia sexual, entre otros motivos; distinguir por las calificaciones que el
puesto exige no es discriminar [LFT, arts. 3 y 133 fr. I]. La SCJN resolvió que un anuncio con límite de edad, sexo o
apariencia es ilícito y ordenó retirarlo [SCJN, ADR 968/2010 y 1958/2020].

**Prueba obligatoria.** `tests/Feature/Recruitment/AiSupportTest.php`: «flags short discriminatory phrases of whole
words, and warns for them on publishing» y «analyzes the saved vacancy: gaps and phrases with their reason, a phrase not
in it kept without it, kept for the editor».

### C-02. El formulario no pide edad, sexo, estado civil, foto ni salud · Ley + Nuestro

**Qué hacemos.** La postulación pide nombre, correo, celular, CV, la fuente y las preguntas que RH escribió para la
vacante. No tiene campos para edad, sexo, estado civil, foto ni salud, y si alguien los manda igual, no se guardan. Los
datos sensibles (salud, origen, religión) no se recaban en el reclutamiento.

**Qué dice la ley.** Además de la LFT (C-01), la LFPDPPP pide consentimiento expreso y por escrito para tratar datos
sensibles [LFPDPPP, art. 8], y la SCJN señaló que una plataforma no debe incitar a discriminar con sus campos [SCJN,
ADR 1956/2020].

**Lo que es nuestro.** No ofrecer esos campos en lugar de pedir el consentimiento expreso: el puesto no los necesita, y
un dato que no se recaba no se puede usar mal. El estado civil se pide solo a la persona ya contratada, para su
contrato, y el sexo y la edad salen de su CURP (C-13).

**Prueba obligatoria.** `tests/Feature/Recruitment/ApplyTest.php`: «forbidden fields are ignored and never stored».

### C-03. Nunca se pide certificado de no embarazo · Ley

**Qué hacemos.** La declaración que cierra todo anuncio dice que la empresa nunca pide certificado de no embarazo ni
prueba de VIH para contratar ni para conservar el empleo. La empresa puede reescribirla, y Humetría la publica en la
página de la vacante, en el texto de «Copiar anuncio» y en el paquete de evidencia.

**Qué dice la ley.** La LFT prohíbe exigir certificado de no embarazo [LFT, art. 133 fr. XIV]. La prueba de VIH entra por la NMX-R-025 (ver su C-02).

**Prueba obligatoria.** `tests/Feature/Recruitment/CareersPageTest.php`: «the page shows the non-discrimination
statement and the salary range».

### C-04. Postularse no cuesta · Ley

**Qué hacemos.** La página de vacantes y el formulario son públicos y sin cuenta; ningún paso pide un pago.

**Qué dice la ley.** La LFT prohíbe cobrar por admitir a alguien en el trabajo [LFT, art. 133 fr. III].

**Prueba obligatoria.** `tests/Feature/Recruitment/ApplyTest.php`: «a valid application creates candidate, application,
consents and CV and emails its confirmation».

### C-05. Cada empresa ve solo a sus candidatos · Ley + Nuestro

**Qué hacemos.** Un candidato es de la empresa a la que se postuló. El mismo correo en otra empresa es otro candidato,
sin nada en común; ninguna empresa sabe que alguien se postuló en otra, y no existe una lista compartida de «no
contratables».

**Qué dice la ley.** Un buró laboral no tiene base legal y se considera discriminatorio (investigación §3.7, con la LFT
como base; el criterio de la autoridad está **pendiente de verificar**).

**Prueba obligatoria.** `tests/Feature/Recruitment/ApplyTest.php`: «the same email in another company is another
candidate there».

---

## B. Los datos del candidato (LFPDPPP)

### C-06. Aviso de privacidad y consentimiento al postularse · Ley

**Qué hacemos.** El formulario muestra el aviso de privacidad de la empresa y guarda su versión junto al
consentimiento. Sin la casilla del proceso no hay postulación. Cada consentimiento se puede revocar.
Los avisos por WhatsApp tienen su propia casilla, opcional y sin marcar, que solo cuenta si la persona escribió su
celular. RH nunca consiente por la persona: quien entra capturado a mano no recibe WhatsApp hasta que lo acepta en su
página de seguimiento, donde también lo retira cuando quiera. El consentimiento vale para el número de esa ficha:
aceptar solo toca la ficha del enlace; retirar alcanza todas las fichas del mismo correo. Al unir dos candidaturas manda
la decisión más reciente (en empate, el retiro), y el consentimiento de una ficha nunca pasa a un celular distinto que
conserve la otra. Si RH rectifica el celular, el consentimiento del número anterior se retira.

**Qué dice la ley.** El aviso se pone a disposición al recabar los datos [LFPDPPP, arts. 15 y 16]; el consentimiento
puede ser tácito con el aviso y es revocable [LFPDPPP, art. 7].

**Prueba obligatoria.** `tests/Feature/Recruitment/ApplyTest.php`: «missing process consent fails»;
`tests/Feature/Recruitment/WhatsAppConsentTest.php`.

### C-07. Retención: bloqueo y luego supresión · Ley + Nuestro

**Qué hacemos.** Al terminar el proceso de alguien no contratado corre el plazo de la empresa (6 meses por omisión,
modificable). El proceso también termina cuando la vacante se cierra con la persona aún en él: el plazo corre desde el
cierre. Al vencer, el candidato queda **bloqueado**: no aparece en listas ni búsquedas. Tras el bloqueo (30 días
por omisión) se borra con sus postulaciones, evaluaciones, consentimientos, solicitudes y archivos. Quien fue contratado
conserva sus datos de reclutamiento mientras trabaja en la empresa; cuando se va, el plazo corre desde el día en que
terminó la relación laboral, y si regresa se detiene.

**Qué dice la ley.** Los datos que dejan de ser necesarios se suprimen, previo bloqueo en su caso, al concluir su plazo
de conservación [LFPDPPP, art. 10]. El bloqueo los guarda solo para determinar responsabilidades, sin ningún otro uso,
**hasta que prescriban**; transcurrido ese plazo se cancelan [LFPDPPP, art. 2 fr. III]. Para la cancelación que pide la
persona, ver C-09.

**Lo que es nuestro.** Los 6 meses de conservación por omisión.

**Pendiente de decisión.** Hoy el bloqueo dura 30 días y la empresa no puede cambiarlo. Los 30 días no salen de la ley y
pueden ser más cortos que la prescripción que corresponda. Cuál es la de una persona que se postuló y no fue contratada
no está determinado aquí (**pendiente de verificar** con asesoría legal); para quien sí tuvo relación de trabajo, la regla
general de las acciones de trabajo es de un año, con excepciones [LFT, arts. 516 a 518].

**Prueba obligatoria.** `tests/Feature/Recruitment/RetentionTest.php`: «blocks exactly at the end of the period, not a
day before», «deletes after the block, with its applications, evaluations, consents, requests, links and files, and
frees the quota» y «a candidate left in a vacancy that closed is blocked the period after it closed (I1)».

### C-08. Bolsa de talento con su propio consentimiento · Ley + Nuestro

**Qué hacemos.** Guardar el CV para futuras vacantes necesita una casilla aparte, opcional. Corre su propio plazo (2 años
por omisión, modificable) y 30 días antes se le pide a la persona renovarlo por correo.

**Qué dice la ley.** Una finalidad nueva exige un consentimiento nuevo [LFPDPPP, art. 11].

**Lo que es nuestro.** Los 2 años y el aviso de renovación 30 días antes.

**Prueba obligatoria.** `tests/Feature/Recruitment/RetentionTest.php`: «talent pool runs its own clock and reminds 30
days before».

### C-09. Derechos ARCO en 20 días · Ley + Nuestro

**Qué hacemos.** El candidato ejerce sus derechos desde su enlace personal: pide una copia de sus datos (acceso), pide
corregirlos (rectificación), pide que los borren (cancelación) o se opone a su uso (oposición). Para corregir u oponerse
escribe qué pide, hasta 500 caracteres; ese texto se guarda cifrado, vive y se borra con la solicitud y nunca llega a
logs ni a la bitácora. RH lo ve en «Privacidad» con su vencimiento, la primera por vencer arriba, y atiende cada tipo:

- **Acceso:** responde con una copia de sus datos.
- **Rectificación:** «Corregir datos» cambia el nombre y el teléfono y responde. El correo no se cambia: es la llave de
  su enlace; si pidió cambiarlo, RH le responde que se postule con el correo nuevo.
- **Cancelación** (y una oposición a todo uso): «Cancelar sus datos» le responde, retira como suyas las postulaciones que
  seguían en proceso y lo bloquea ese día; la retención lo borra al terminar el bloqueo (C-07). A quien la empresa
  contrató y sigue trabajando no se le cancelan mientras trabaje: RH responde con la razón.
- **Oposición:** RH responde; si se opone a todo uso, cancela sus datos.

Además puede **salir de la bolsa de talento** desde su enlace, al instante y sin paso de RH: su plazo de retención vuelve
al de la empresa (C-07, C-08). La bitácora registra la corrección (qué campos, nunca sus valores), la cancelación (qué
solicitud y cuántas postulaciones retiró) y la salida de la bolsa, sin lo que la persona escribió.

**Qué dice la ley.** La respuesta a una solicitud ARCO se comunica en un máximo de 20 días desde que se recibe y, si
procede, se hace efectiva en los 15 días siguientes; ambos plazos pueden ampliarse una sola vez por un periodo igual si
las circunstancias lo justifican [LFPDPPP, art. 31]. Los días son **hábiles** [LFPDPPP, art. 2 fr. VIII]. La cancelación
lleva a un periodo de bloqueo, igual al plazo de prescripción de las acciones derivadas de la relación jurídica que
funda el tratamiento, y después a la supresión, de la que **se avisa a la persona** [LFPDPPP, art. 24]. No hay
obligación de cancelar lo necesario para cumplir un contrato o lo que la ley manda tratar [LFPDPPP, art. 25 fr. I y II].
El consentimiento se puede revocar [LFPDPPP, art. 7].

**Lo que es nuestro.** Contar 20 días **naturales**, más estricto que la ley: nunca deja vencer el plazo. Que el correo
no se corrija desde RH, los 500 caracteres y que quien trabaja en la empresa conserve sus datos mientras trabaje
(decisiones del 2026-11-30).

**Pendiente de decisión.** El bloqueo de una cancelación dura los mismos 30 días de C-07, y al borrar no se manda el aviso
que pide el art. 24: la persona solo recibe la respuesta a su solicitud, el día del bloqueo. Tampoco se usa la ampliación
del plazo.

**Prueba obligatoria.** `tests/Feature/Recruitment/CandidateStatusTest.php`: «data request starts the legal clock», «a
candidate asks to correct, erase or oppose the use of their data…» y «leaves the talent pool from the link at once…»;
`tests/Feature/Recruitment/DataRequestsTest.php`: «lists the open requests, the first due on top, with their 20-day
clock»; `tests/Feature/Recruitment/DataRequestRightsTest.php`: «corrects the name and the phone…», «cancels the data a
candidate asked to erase…» y «does not cancel the data of someone the company hired while they work there».

---

## C. La IA de apoyo

### C-10. La IA nunca decide: una persona mueve cada etapa · Ley + Nuestro

**Qué hacemos.** La IA analiza la vacante, redacta un borrador, propone preguntas y lee el CV criterio por criterio con
la cita que lo respalda. Nunca cambia una etapa ni una disposición: cada movimiento lo hace una persona y queda en el
historial. La pantalla dice «Punto de partida. La decisión es de quien entrevista».

**Qué dice la ley.** La persona puede oponerse a un tratamiento automatizado, sin intervención humana, que evalúe su
rendimiento profesional [LFPDPPP, art. 26 fr. II].

**Lo que es nuestro.** Que la IA nunca mueva a nadie, ni siquiera con revisión posterior: la ley da el derecho a
oponerse, no prohíbe apoyar la decisión. Las funciones de la IA y la leyenda de la pantalla son nuestras.

**Prueba obligatoria.** `tests/Feature/Recruitment/AiSupportTest.php`: «never changes the stage nor the disposition of
the application».

### C-11. Quien se opone a la IA no se evalúa con ella · Ley + Nuestro

**Qué hacemos.** Si la empresa enciende la IA, el formulario lo avisa y la persona puede oponerse al postularse o
después, por ARCO. Quien se opuso, o a quien el aviso no le llegó, no se evalúa con IA, y su ficha lo dice. Lo que llega
al modelo va sin nombre, correo, teléfono, CURP, fecha de nacimiento ni edad.

**Qué dice la ley.** El derecho de oposición del art. 26 fr. II de la LFPDPPP (C-10).

**Lo que es nuestro.** Quitar los datos personales del CV antes del modelo: la ley no lo pide, pero lo que el modelo no
ve no puede pesar en su lectura.

**Prueba obligatoria.** `tests/Feature/Recruitment/AiSupportTest.php`: «never assesses a candidate who opposed, nor one
the notice has not reached» y «sends the assessor the CV without the name, email, phone, CURP, birth date or age, and the
criteria by number».

---

## D. La oferta y el contrato

### C-12. Periodo de prueba de 30 días, o 180 para dirección o especialistas · Ley

**Qué hacemos.** La oferta acepta un periodo de prueba de hasta 30 días, o hasta 180 si RH marca el puesto como de
dirección o de especialista. Más que eso se rechaza, en el formulario y en la acción.

**Qué dice la ley.** En relaciones por tiempo indeterminado o de más de 180 días puede pactarse un periodo de prueba de
hasta 30 días, o hasta 180 para puestos de dirección, gerenciales o de administración, o labores técnicas o profesionales
especializadas [LFT, art. 39-A]. Va por escrito; si no, la relación es por tiempo indeterminado [LFT, art. 39-C]. No se
prorroga ni se repite con la misma persona, ni se encima con la capacitación inicial [LFT, art. 39-D].

**Pendiente.** La oferta revisa los días, no el tipo de relación: hoy acepta periodo de prueba en un contrato temporal de
180 días o menos y junto a la capacitación inicial. RH debe revisarlo.

**Prueba obligatoria.** `tests/Feature/Recruitment/OffersTest.php`: «probation over 30 days without the flag fails» y
«the action itself refuses a probation the law does not allow».

### C-13. El contrato del artículo 25 parte de la oferta aceptada · Ley + Nuestro

**Qué hacemos.** La oferta guarda salario, inicio, tipo de relación y periodo de prueba; al aceptarse se registra su
versión exacta, la fecha y hora en UTC, la dirección IP y el navegador. Con ella el módulo Ingreso arma el contrato, y
a la persona ya contratada le pide los datos que faltan: CURP, RFC, NSS y beneficiarios, y para la fracción I el estado
civil, la nacionalidad y el domicilio. Al candidato nunca se le pregunta el sexo: lo registra RH al contratar (lo pide
el alta en el IMSS), la CURP lo confirma y la persona dice si no coincide; la edad sale de la CURP. Las pruebas del
contrato llegan con Ingreso.

**Qué dice la ley.** El contrato escrito lleva los datos de las partes (CURP y RFC), el tipo de relación y el periodo de
prueba, los servicios, el lugar, la jornada, el salario y el día de pago, la capacitación, los descansos y vacaciones, y
los beneficiarios [LFT, art. 25].

**Lo que es nuestro.** Pedir esos datos solo después de contratar, nunca en la postulación (C-02).

**Prueba obligatoria.** `tests/Feature/Recruitment/OffersTest.php`: «accepting records version, UTC time, IP and user
agent».

### C-14. Los documentos de ingreso nunca incluyen embarazo, VIH ni salud reproductiva · Ley + Nuestro

**Qué hacemos.** Al dar de alta a una persona en un centro de trabajo, o al contratarla, se abre su expediente de ingreso
con los documentos del catálogo de la empresa: INE, CURP, constancia de situación fiscal, NSS, comprobante de domicilio,
acta de nacimiento, cuenta para nómina y, si aplica, el aviso de retención Infonavit. La empresa ajusta el catálogo, pero
no acepta un documento cuyo nombre pida un certificado de no embarazo o de no gravidez, una prueba de VIH o datos de
salud reproductiva, se escriba como se escriba. RH acepta o rechaza cada documento con su motivo; abrir uno queda en la
bitácora.

**Qué dice la ley.** La LFT prohíbe exigir certificado de no embarazo para contratar, conservar o ascender a una persona
[LFT, art. 133 fr. XIV]. La prueba de VIH entra por la NMX-R-025 (ver su C-02).

**Lo que es nuestro.** Que el catálogo lo impida en lugar de solo advertirlo, y extenderlo a la salud reproductiva.

**Prueba obligatoria.** `tests/Feature/Onboarding/DocumentReviewTest.php`: «a requirement named «Certificado de no
embarazo» is refused».

### C-15. El contrato se imprime solo con sus diez fracciones del artículo 25 · Ley + Nuestro

**Qué hacemos.** El módulo Ingreso escribe el contrato con la oferta aceptada, los datos que la persona capturó en «Mi
ingreso» y lo que RH escribe en «Completar contrato», que manda sobre la oferta. Sin oferta (alta a mano), RH escribe
todo. RH escribe siempre lo que la oferta no dice: el día y el lugar de pago y, en un contrato por tiempo u obra
determinados, la fecha de término. El sexo y la edad salen de la CURP; la edad, al día de ingreso. Mientras falte algo
de una fracción, el contrato no se imprime y la pantalla dice cuál fracción falta y qué le falta. El periodo de prueba que
queda en el contrato respeta C-12, lo escriba quien lo escriba. Se imprime con el navegador, en el membrete de la
empresa, y se firma en papel.

**Qué dice la ley.** El contrato escrito lleva: I, nombre, nacionalidad, edad, sexo, estado civil, CURP, RFC y domicilio
del trabajador y del patrón; II, si es por obra o tiempo determinado, por temporada, de capacitación inicial o por tiempo
indeterminado, y en su caso el periodo de prueba; III, los servicios; IV, el lugar; V, la jornada; VI, el salario; VII,
el día y el lugar de pago; VIII, la capacitación; IX, los días de descanso, las vacaciones y las demás condiciones; X, los
beneficiarios [LFT, art. 25]. El texto de cada fracción se cotejará con el oficial (**pendiente de verificar**).

**Lo que es nuestro.** Negar la impresión en lugar de solo advertir, y escribir las fracciones VIII y IX con los mínimos
de la ley (arts. 69, 76, 80, 87 y 153-A) más lo que la oferta prometió.

**Prueba obligatoria.** `tests/Feature/Onboarding/EmploymentContractTest.php`: «fills every fraction from the accepted
offer», «printing is blocked with the missing fraction named», «fraction I is incomplete until marital status,
nationality and address are captured» y «probation over the legal limit is refused».

### C-16. El acuse del contrato con la llave no sustituye la firma en papel · Nuestro

**Qué hacemos.** Con el contrato completo, la persona lo lee en «Mi ingreso» y firma un acuse de que lo recibió y lo
leyó (diseño «Firma por documento», §7): lee el contrato, traza su firma y la confirma con su llave de acceso. El reto que
firma la llave es la huella del manifiesto del acta, que incluye la huella del texto exacto que leyó, y el texto queda
congelado (cifrado) en el acta. Nunca en la tableta del centro (el salario quedaría en una pantalla compartida) y nunca
como «Confirmación sin firma»: quien no tiene llave la crea antes de firmar. El acuse guarda el id del acta, la fecha, la
huella y el texto que leyó, cifrado; los acuses anteriores a las actas conservan la llave que los firmó y nunca se rotulan
«sin firma». RH ve en «Contrato» el nivel y el folio del acta y la puede imprimir quien revisa los documentos; la persona
la ve e imprime desde «Mi ingreso»; cada acta se verifica por su folio y QR. Si después RH cambia los términos del contrato y el texto queda
distinto del que leyó, el acuse deja de valer: el expediente vuelve a «Mi ingreso» para que firme otro, y RH ve el acuse
pendiente. Si la persona ya tiene otro expediente abierto, este no se reabre y RH lo ve pendiente igual. Un cambio hecho
en otra parte (la dirección del centro, el puesto, la razón social, la oferta) no invalida un acuse ya firmado. La
pantalla dice que el acuse no sustituye su firma en papel. El expediente se completa cuando todos los documentos
obligatorios están aceptados y el contrato tiene un acuse vigente. RH puede pedirle el acuse desde el contrato con «Pedir
el acuse en su portal», mientras haya uno que pedir: le llega por correo y, si la empresa la alcanza ahí, por WhatsApp
(C-17).

**Lo que es nuestro.** Todo: la ley pide el contrato por escrito (C-15), y lo que vale ante la autoridad laboral es el
firmado en papel (hasta que un abogado diga otra cosa). El acuse es evidencia de entrega, no una firma electrónica del
contrato.

**Prueba obligatoria.** `tests/Feature/Onboarding/EmploymentContractTest.php`: «acknowledgement needs a valid passkey
signature for this contract», «a changed contract needs a new acknowledgement», «reopens «Mi ingreso» when RH changes
the terms of a completed file, for a new acknowledgement» y «does not outdate the acknowledgement when the center address
or the job title change elsewhere» y «has the key sign the exact text shown: a signature over another hash is refused»; `tests/Feature/Onboarding/ContractSignatureTest.php`.

## E. Avisos de ingreso

### C-17. La persona nueva sabe por correo y por WhatsApp qué le toca entregar · Nuestro

**Qué hacemos.** Tres avisos llevan a la persona a «Mi ingreso»:

- **Documentos por entregar**, al abrirse su expediente. Sale **5 minutos después** de abrirlo: en una contratación,
  la invitación a su portal se encola en el mismo momento y debe llegar antes, porque sin portal el aviso no tiene a dónde
  llevarla. Si al salir el expediente ya no está abierto (completo o cancelado) o no le queda ningún documento por
  entregar, no se manda.
- **Documento rechazado**, cuando RH rechaza uno, mientras siga rechazado.
- **Contrato por acusar**, cuando RH pide el acuse desde el contrato (C-16).

Cada aviso sale siempre por correo a quien tiene correo y, además, por WhatsApp (plantillas `onboarding_documents_v1`,
`onboarding_document_rejected_v1` y `contract_to_acknowledge_v1`, del tema «Nuevo ingreso», que la persona no puede
apagar) cuando la empresa la alcanza ahí, con las reglas de los avisos del portal. El WhatsApp solo dice la empresa: nunca
el documento, el motivo ni el contrato. A quien ya no está activo no le llega nada. Quien vino en un padrón sindical
incompleto (sin género o sin centro) recibe solo el correo hasta que su ingreso lo complete.

**Lo que es nuestro.** Todo: la ley no regula cómo se avisa. El retraso de 5 minutos es una decisión del diseño de avisos
(2026-11-30).

**Prueba obligatoria.** `tests/Feature/Onboarding/WhatsAppNoticesTest.php`.

### C-18. Mientras le falten documentos o se acerque su primer día, se le recuerda · Nuestro

**Qué hacemos.** Una tarea diaria, a las 8:30 (hora de la Ciudad de México), manda dos recordatorios:

- **Documentos pendientes**: a quien tiene el expediente abierto con documentos por entregar o rechazados, **cada 3 días
  hábiles** desde que se abrió (o desde el recordatorio anterior), **máximo 2 recordatorios**. Dice cuántos le faltan.
- **Primer día**: **el día hábil anterior** a su primer día (el de la oferta que aceptó o, sin oferta, el de su alta, como
  lo fecha el contrato), una sola vez. Un primer día en sábado, domingo o día de descanso se recuerda el día hábil anterior.
  No sale a quien cambia de puesto ni a quien tiene el expediente cancelado.

Los días hábiles son de lunes a viernes sin los descansos obligatorios del art. 74 LFT; los días festivos que la empresa
agrega en Vacaciones no cuentan. Correr la tarea dos veces el mismo día no repite ninguno. Cada recordatorio sale siempre
por correo a quien tiene correo y, además, por WhatsApp (`onboarding_documents_reminder_v1` y `first_day_reminder_v1`, del
tema «Nuevo ingreso», que la persona no puede apagar) con las reglas de C-17. El WhatsApp dice solo cuántos documentos
faltan, la empresa y la fecha. A quien ya no está activo no le llega nada.

**Lo que es nuestro.** Todo: la ley no regula cómo se recuerda. Los 3 días hábiles, el máximo de 2 y el día hábil anterior
son decisión del diseño de avisos (2026-11-30).

**Prueba obligatoria.** `tests/Feature/Onboarding/RemindNewcomersTest.php`.

## F. Avisos de entrevistas

### C-19. La persona candidata sabe por correo y por WhatsApp cuándo es su entrevista, o si se canceló · Nuestro

**Qué hacemos.** Agendar una entrevista manda a la persona candidata y a cada entrevistador la invitación por correo, con
su archivo de calendario (`.ics`). Cambiar la fecha, el lugar o el enlace manda la invitación nueva, que reemplaza la
anterior en su calendario (misma UID, secuencia más uno).

A la persona candidata, además del correo, le llega un WhatsApp cuando aceptó ese canal (C-06): `interview_scheduled_v1`
al agendarla e `interview_rescheduled_v1` al cambiarla. Esa plantilla dice «cambió la fecha», así que **solo sale si
cambió la hora de inicio**: un lugar o un enlace nuevos van solo por correo. El WhatsApp dice la empresa, la vacante, el día
y la hora; nunca el lugar. A quienes entrevistan nunca les llega un WhatsApp.

**Cancelar una entrevista** también avisa a todos: a la persona candidata por correo y por WhatsApp
(`interview_cancelled_v1`: la empresa, la vacante y el día), y a cada entrevistador solo por correo. Ambos correos llevan
el `.ics` de cancelación (misma UID, secuencia más uno), que la quita de su calendario. Una entrevista cancelada no se
reagenda ni se cancela otra vez, y deja de contar en el tablero, la ficha, el portal de quien entrevista y Humi; para
verla de nuevo se agenda otra. Una entrevista con evaluaciones enviadas ya ocurrió: no se cancela.

**Lo que es nuestro.** Todo: la ley no regula cómo se avisa una entrevista. Decisión del diseño de avisos (2026-11-30).

**Prueba obligatoria.** `tests/Feature/Recruitment/InterviewsTest.php`, `tests/Feature/Recruitment/CancelInterviewTest.php` y
`tests/Feature/Recruitment/CandidateWhatsAppTest.php`.

### C-20. Se le recuerda su entrevista la víspera y su propuesta antes de que venza · Nuestro

**Qué hacemos.** Una tarea diaria, a las 8:00 (hora de la Ciudad de México), recuerda a la persona candidata cada
entrevista **de mañana** que no se canceló, una sola vez; si se cambia la fecha después del recordatorio, se recuerda de
nuevo la víspera de la nueva. A las 8:05 otra tarea le recuerda cada propuesta enviada que **vence en 2 días hábiles**,
una sola vez; una que vence en sábado, domingo o día de descanso se recuerda el mismo día que las del día hábil siguiente,
para que ninguna se quede sin recordatorio. Una propuesta ya contestada, retirada o vencida no se
recuerda.

Los días hábiles son de lunes a viernes sin los descansos obligatorios del art. 74 LFT. Correr la tarea dos veces el mismo
día no repite ninguno. El recordatorio sale siempre por correo y, además, por WhatsApp a quien lo aceptó (C-06):
`interview_reminder_v1` (la vacante, la empresa y la hora) y `offer_expiring_v1` (la vacante, la empresa y el día), con
las mismas reglas de C-19: solo a quien sigue en el proceso, no está bloqueado y tiene correo. A quienes entrevistan no
se les recuerda nada.

**Lo que es nuestro.** Todo: la ley no regula cómo se recuerda. Las 8:00 de la víspera y los 2 días hábiles son decisión
del diseño de avisos (2026-11-30).

**Prueba obligatoria.** `tests/Feature/Recruitment/CandidateRemindersTest.php`.

---

## Historial

- **2026-11-28 · v1 (propuesta).** Primera versión, escrita con lo que recoge la investigación del módulo (§3.7) y las
  decisiones del diseño (D2, D3, D7). Sin cotejar con el texto oficial: la LFT, la LFPDPPP 2025 y las sentencias de la
  SCJN (ver [`fuentes/`](fuentes/README.md)).
- **2026-11-30 · C-17.** Sección E, avisos de ingreso por correo y WhatsApp: documentos al abrir el expediente (5 minutos
  después, tras la invitación al portal), documento rechazado y contrato por acusar. C-16 deja de decir que el acuse se
  pide solo por correo.
- **2026-11-30 · C-18.** Recordatorios diarios de ingreso: documentos pendientes cada 3 días hábiles, máximo 2, y el
  primer día el día hábil anterior.
- **2026-11-30 · C-19.** Sección F, avisos de entrevistas: el WhatsApp de una entrevista reagendada sale solo si cambió la
  hora de inicio.
- **2026-11-30 · C-19.** Cancelar una entrevista avisa a la persona candidata por correo y WhatsApp, y a quienes
  entrevistan por correo con el `.ics` de cancelación (enmienda de Victor, 2026-11-30).
- **2026-12-01 · C-20.** Recordatorios diarios a la persona candidata: la entrevista de mañana a las 8:00 y la propuesta
  que vence en 2 días hábiles a las 8:05, una sola vez cada una.
- **2026-12-03 · Cotejo de plazos de privacidad y periodo de prueba** contra el texto oficial. C-09: los 20 días son
  hábiles (art. 2 fr. VIII) y el plazo está en el art. 31; la cancelación y el bloqueo son del art. 24, no del 25. C-07:
  la ley sí liga el bloqueo a la prescripción (arts. 2 fr. III y 24); los 30 días quedan pendientes de decisión, igual
  que el aviso al borrar tras una cancelación. C-12: duraciones en el art. 39-A, escrito en el 39-C, no repetición en el 39-D. Ningún comportamiento cambió.
- **2026-12-05 · C-16.** El acuse del contrato es un acta de firma (diseño «Firma por documento»): trazo y llave, cuyo
  reto es la huella del manifiesto con el texto; nunca en la tableta ni sin firma. La firma válida sigue en papel.

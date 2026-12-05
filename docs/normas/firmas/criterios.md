# Criterios de las firmas por documento (acta de firma) en Humetría

Versión 1 (propuesta) · 5 de diciembre de 2026 · Diseño: `docs/superpowers/specs/2026-12-05-worker-signatures-design.md`.

Este documento explica **cómo firma una persona (o una cuenta) un documento en Humetría y qué prueba esa firma**. Cada
criterio dice qué hace la plataforma y de dónde sale la decisión. **Manda** sobre cualquier otro documento del repositorio
en cuanto a la interpretación: si el código o un diseño lo contradicen, se corrige el código o el diseño, o se actualiza
este documento con su justificación.

Cada criterio marca su origen en el título:

- **Ley**: lo dice la ley.
- **Humetría**: es una regla de la plataforma, donde la ley calla o hay que elegir cómo hacerlo. Nunca se presenta en
  pantalla como texto de la ley.
- **Ley + Humetría**: la ley explica por qué importa y la forma de llevarlo es nuestra; el criterio separa una de otra.

Fuentes:

- **[LFT]** Ley Federal del Trabajo. Texto vigente: PDF de la Cámara de Diputados, última reforma publicada en el DOF el
  14-05-2026 (<https://www.diputados.gob.mx/LeyesBiblio/ref/lft.htm>, consultado el 05-12-2026). Se usan los artículos 33,
  101, 132 (fracc. XXXIV), 776 (fracc. VIII), 802, 804, 836-B y 836-D, **resumidos** con nuestras palabras; ninguna frase va
  entre comillas como si fuera la ley. **Cotejo (05-12-2026):** el PDF vigente no se pudo leer como texto, así que cada
  resumen se cotejó con el decreto oficial que dio su texto, leído en el DOF o en SIDOF:
  - 132-XXXIV: decreto DOF 01-05-2026 (jornada), <https://sidof.segob.gob.mx/notas/docFuente/5786537>.
  - 33 y 101: decreto DOF 01-05-2019 (justicia laboral), <https://dof.gob.mx/nota_detalle.php?codigo=5559130&fecha=01/05/2019>.
  - 776-VIII, 802 (segundo párrafo), 804 (fracc. IV y último párrafo), 836-B y 836-D: decreto DOF 30-11-2012,
    <https://dof.gob.mx/nota_detalle.php?codigo=5280815&fecha=30/11/2012>. El de 2019 añadió a 776 las fracciones IX y X
    (la VIII sigue igual) y reformó 836-D (fracciones I, IV y V y un párrafo), cuyo texto nuevo no se pudo leer.

  **Pendiente:** el cotejo con el texto vigente consolidado de los nueve artículos, por si una reforma posterior a esos
  decretos los tocó (la del 14-05-2026 incluida); el texto de 836-D tras la reforma de 2019 (la de 2012 habla de la Junta;
  la de 2019 reformó sus fracciones I, IV y V); el primer párrafo de 802, y la fracción I de 804 (qué documentos son: el
  resumen «los contratos individuales» viene del diseño).
- **[Jornada]** `docs/normas/jornada/criterios.md` (acuerdo de registro y confirmación de la semana).
- **[Reclutamiento]** `docs/normas/reclutamiento/criterios.md`, C-16 (acuse del contrato).

**Lo que Humetría no hace ni promete.** No es firma electrónica avanzada ni e.firma, no emite constancia de conservación
NOM-151 y **nunca dice que una firma de la plataforma vale lo mismo que una firma autógrafa**. Lo que da es evidencia: quién
firmó, qué texto exacto, cuándo y con qué, guardada de forma que se pueda volver a comprobar.

---

## A. El acta

### C-01. Cada firma deja un acta con el texto congelado · Humetría

**Qué hacemos.** Cada documento firmado deja un **acta**: la empresa; quién firma (una persona trabajadora o una cuenta)
con su nombre de ese momento; el tipo y la referencia del documento, su título y su **texto tal como se leyó**, guardado
cifrado (si el documento es un PDF subido, la huella de sus bytes); el trazo; cómo se firmó; un código de verificación y
la hora en UTC. El módulo que pidió la firma guarda solo el id del acta junto a su acuse.

**Por qué.** Sin el texto exacto, una firma no dice qué se aceptó. Congelarlo en el momento hace que un cambio posterior
del documento no reescriba lo firmado.

### C-02. El acta no se cambia ni se borra · Humetría

**Qué hacemos.** El acta es de **solo inserción**: un trigger de Postgres rechaza cambios, borrados y vaciados (solo se
borran las actas de la empresa demo, para reiniciarla). Su id es un UUID v4 aleatorio. **No guarda la dirección IP.** Si
el documento cambia, el acta no se toca: el módulo marca su acuse como vencido y pide otra firma (C-13).

### C-03. Tres niveles, con nombre fijo · Humetría

**Qué hacemos.** Cada confirmación se rotula siempre con uno de estos nombres:

| Nivel | Cómo se dio | Se llama |
|---|---|---|
| Fuerte | la llave de la persona, o la llave de acceso de una cuenta | «Firmado con su llave» |
| Media | en la tableta del centro: gafete, PIN y trazo | «Firmado en la tableta» |
| Sin firma | un botón tras una prueba reciente, sin llave | «Confirmación sin firma» |

Solo los dos primeros dejan acta. La «Confirmación sin firma» queda como antes en su módulo, sin acta, folio ni QR (C-09).

### C-04. La llave firma la huella del documento · Humetría

**Qué hacemos.** Con los datos del acta se arma un **manifiesto** canónico (versión, empresa, firmante, documento con la
huella de su texto y de su archivo, huella del trazo y el número único del acta). Su huella SHA-256 **es el reto** que
firma la llave, de un solo uso y válido 60 segundos. El acta guarda la respuesta completa de la llave, una copia de su
llave pública y dónde se firmó, así que se vuelve a verificar aunque la llave se revoque o se borre después.

Una cuenta (la Comisión, quien declara que una norma no aplica) firma con una de **sus llaves de acceso**; sin llave, la
crea antes de firmar: **la contraseña no basta**. El logo y el color de la empresa no entran en la huella: cambiar la marca
no cambia lo firmado.

### C-05. El trazo: solo coordenadas, cada vez · Humetría

**Qué hacemos.** La persona traza su firma **cada vez** que firma; nunca se guarda para estamparla después. Se guardan solo
coordenadas enteras en una caja de 1000 × 400 (de 1 a 40 trazos, de 2 a 500 puntos cada uno, 4 000 en total), **sin
presión, velocidad ni tiempos**, para no capturar datos biométricos. «No puedo trazar» firma solo con la llave y el acta
impresa lo dice («Sin trazo: firmó solo con su llave»).

## B. Dónde y cómo se firma

### C-06. Qué se firma, quién y dónde · Humetría

| Documento | Firma | Trazo | Tableta | Sin firma |
|---|---|---|---|---|
| Acuse de política (difusión NOM-035) | persona | sí | sí | sí, sin llave |
| Acuse de documento de teletrabajo | persona, o integrante de la Comisión con cuenta | sí | solo la persona | solo la persona sin llave |
| Respuesta sobre equipo (recibe o rechaza, con su motivo) | persona | sí | no | sí, sin llave |
| Autorización de visita | persona | sí | no | sí, sin llave |
| Acuse de riesgos (Ley Silla) | persona | sí | sí | sí, sin llave |
| Constancia anual de vacaciones | persona | sí | sí | sí, sin llave |
| Acuse del contrato | persona | sí | **no** | **nunca** |
| Acuerdo de registro de jornada | persona | sí | sí | **nunca** |
| Confirmación u objeción de la semana | persona | **no** | sin acta (C-10) | no |
| Evaluación de riesgo (Ley Silla) | integrante de la Comisión, con cuenta | sí | no | no |
| Constancia «la norma no aplica» (NOM-037, Ley Silla) | quien la declaró, con cuenta | sí | no | no |

El contrato no va a la tableta porque mostraría el salario en una pantalla compartida; el equipo y las visitas, porque
son del teletrabajo. El acuerdo de jornada se firma en un paso aparte, una vez por versión, antes de la primera marca.

### C-07. La tableta del centro · Humetría

**Qué hacemos.** «Documentos por firmar» funciona solo en empresas con Asistencia y solo en una pantalla ya emparejada a la
que RH permitió marcar. La persona se identifica con su gafete y su PIN; solo entonces ve sus documentos que se firman en
tableta (política, documentos de teletrabajo, riesgos, constancia de vacaciones y acuerdo de jornada). Lee, traza y vuelve
a escribir su PIN; el acta queda de nivel medio con el gafete. Sin un toque en 60 segundos la pantalla olvida a la persona;
para leer un documento largo tiene hasta 10 minutos. A quien no se identificó nunca le muestra un documento.

### C-08. Firmar con la llave · Humetría

**Qué hacemos.** Desde su celular (portal) o el panel, la persona lee el documento completo, traza su firma y la confirma
con su llave (huella, rostro o PIN del teléfono). Si entre que leyó y firmó el documento cambió, no se firma y se le pide
leerlo de nuevo. Después puede ver e imprimir su acta.

### C-09. Confirmación sin firma · Humetría

**Qué hacemos.** Quien **no tiene llave** puede seguir confirmando con un botón tras una prueba reciente (código por
correo), como antes, en los documentos que lo admiten (C-06); se rotula «Confirmación sin firma» y se le invita a crear su
llave. Quien ya tiene llave no puede usarla: se le manda a firmar. No deja acta. El contrato y el acuerdo de jornada
**nunca** la admiten. La lista en papel y el registro manual de cada módulo se conservan.

### C-10. La semana confirmada u objetada · Ley + Humetría

**Qué dice la ley.** El registro electrónico de la jornada hace prueba plena si se acredita que fue acordado [LFT 132-XXXIV];
la confirmación semanal es de [Jornada].

**Qué hacemos.** La respuesta de la persona sobre su semana se firma con su llave, **sin trazo** (es semanal), y cada
respuesta deja su acta: una nueva no borra la anterior. La semana que se contesta en la tableta, con gafete y PIN, se
contesta como antes y **no deja acta**.

## C. Evidencia

### C-11. El acta impresa · Humetría

**Qué hacemos.** El «Acta de firma» se imprime con el navegador desde el texto congelado: documento, trazo, nombre, fecha
en hora de México, método, nivel, huella, folio y QR, con la marca vigente de la empresa. La persona imprime siempre las
suyas. El acta de otra persona la imprime solo quien tiene el permiso del módulo y ve ese centro en sus páginas; cada
impresión va a la bitácora. Si el texto ya no se puede descifrar, el acta lo dice; nunca imprime un bloque vacío.

### C-12. La verificación pública · Humetría

**Qué hacemos.** El QR del acta abre una página pública, sin cuenta ni cookies, con límite de 30 consultas por minuto, que
no se indexa. Dice la empresa, el **tipo** de documento (nunca su título), la fecha, el método, la huella, el nombre
abreviado («J. P. R.») y si la firma verifica. Un acta de tableta solo comprueba su huella, porque no hay llave. **Nunca**
muestra el texto, el trazo ni el nombre completo. Un código desconocido responde como cualquier dirección que no existe.

### C-13. Cuándo vence un acta · Humetría

**Qué hacemos.** Cada módulo conserva su regla: la política y los documentos de teletrabajo, con una versión nueva; el
acuerdo de jornada, con una versión nueva de su texto; los riesgos de Ley Silla, solo con una evaluación nueva firmada
(cambiar medidas no la vuelve a pedir); la constancia de vacaciones, solo al reemitirse; el contrato, solo si RH cambia sus
términos; la constancia «no aplica», al declararse de nuevo. El acta vieja no cambia: queda como evidencia de lo que se
firmó entonces.

### C-14. Lo que sigue en papel · Ley + Humetría

**Qué dice la ley.** Firmar un escrito es poner al pie o al margen la firma autógrafa o la huella digital de quien lo hace
[LFT 802]; los recibos de pago impresos llevan firma autógrafa y el CFDI puede sustituirlos [LFT 101]; un convenio o
liquidación va por escrito y se ratifica ante el Centro de Conciliación o el Tribunal [LFT 33]; los contratos individuales
se conservan mientras dure la relación y un año después [LFT 804].

**Qué hacemos.** Siguen en papel, o fuera de las firmas: **la firma válida del contrato** (el acuse digital no la sustituye,
[Reclutamiento] C-16), finiquitos y convenios, recibos de pago (CFDI), el reglamento de la comisión mixta y las actas de
varias partes (se sigue subiendo el escaneo), el informe de resultados, las solicitudes y aprobaciones internas
(permisos, gastos, correcciones) y los carteles.

### C-15. Qué vale una firma de la plataforma, y lo pendiente de abogado · Ley + Humetría

**Qué dice la ley.** Los medios electrónicos, el documento digital y la firma electrónica se admiten como prueba
[LFT 776-VIII]; la ley define la firma electrónica y la avanzada, y de la avanzada (con certificado y clave privada) dice
que produce los mismos efectos que la autógrafa [LFT 836-B]; un documento digital ofrecido como prueba va a peritos que
dicen si su información está íntegra e inalterada desde que se generó [LFT 836-D].

**Qué hacemos.** Ofrecemos evidencia que un perito puede revisar: el texto exacto, la huella, la respuesta de la llave y su
verificación (C-04, C-12). **No** decimos que equivalga a la firma autógrafa.

**Pendiente de abogado.** El valor de un trazo en pantalla, las tesis aplicables, el Código de Comercio y la constancia
NOM-151 (que la huella guardada permitiría sellar después). Hasta que un abogado lo diga, la plataforma no promete más.

### C-16. Nunca en lo anónimo · Humetría

**Qué hacemos.** Nada liga un acta con una respuesta anónima: las encuestas (NOM-035, clima y pulso, encuestas propias) y
las denuncias no usan las firmas, y una regla de arquitectura lo prueba.

### C-17. Lo que Humi sabe de las firmas · Humetría

**Qué hacemos.** Humi solo recibe **conteos**: las actas firmadas por módulo, con su llave o en la tableta, y cuántas firmas
espera cada módulo. Nunca quién firmó, el texto, el trazo, el folio ni el código. Cada módulo se cuenta solo si la empresa
lo tiene y solo a quien ve esa área en el panel. «Por firmar» es lo que cada módulo espera hoy: una evaluación de riesgo
cuenta cuando ya se puede firmar (completa y con la persona en su puesto), no mientras le falta un dato; la semana no se
cuenta aquí: lo que falta contestar de cada semana lo dice Asistencia. Los conteos de «por firmar» son de toda la empresa,
aun para un rol limitado a algunos centros de trabajo.

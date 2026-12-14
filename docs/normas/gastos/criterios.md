# Criterios de Gastos (anticipos, reembolsos y comprobación con CFDI) en Humetría

Versión 1 (propuesta) · 27 de noviembre de 2026.

Este documento explica **cómo funciona Gastos y por qué**. Cada criterio dice qué hace la plataforma y de dónde sale la
decisión. **Manda** sobre cualquier otro documento del repositorio en cuanto a la interpretación: si el código o un diseño
lo contradicen, se corrige el código o el diseño, o se actualiza este documento con su justificación.

Cada criterio marca su origen en el título:

- **Ley**: lo dice la ley, citada literal.
- **Humetría**: es una regla de la plataforma, donde la ley calla o hay que elegir cómo hacerlo. Nunca se presenta en
  pantalla como texto de la ley.
- **Ley + Humetría**: la ley explica por qué importa y la forma de llevarlo es nuestra; el criterio separa una de otra.

Fuentes:

- **[LISR]** Ley del Impuesto sobre la Renta, PDF de la Cámara de Diputados, texto vigente, última reforma publicada en el
  DOF el 01-04-2024 (descargado el 2026-11-27, SHA-256 `803c2875…f786`). <https://www.diputados.gob.mx/LeyesBiblio/pdf/LISR.pdf>
  Se usan los artículos 27 (fracc. III), 28 (fracc. V), 93 (fracc. XVII) y 99 (fracc. VI).
- **[SAT-Verifica]** Servicio público del SAT «Verificación de Comprobantes Fiscales Digitales por Internet», que pide el
  folio fiscal (UUID), el RFC emisor, el RFC receptor y el total. <https://verificacfdi.facturaelectronica.sat.gob.mx/>
  La plataforma consulta su servicio web, `https://consultaqr.facturaelectronica.sat.gob.mx/ConsultaCFDIService.svc`.
- **[c_ClaveProdServ]** Catálogo de productos y servicios del SAT para el CFDI (catálogos del Anexo 20).
- Para los impuestos de la factura (C-23 a C-26), consultadas el 2026-11-29 y citadas con su numeral en
  `docs/superpowers/specs/2026-11-29-gastos-impuestos-cfdi-research.md`:
  - **[XSD40]** y **[XSD33]** Esquemas del CFDI 4.0 y 3.3 del SAT. <http://www.sat.gob.mx/sitio_internet/cfd/4/cfdv40.xsd>
  - **[Guía]** Anexo 20, Guía de llenado de los CFDI, revisión 3 del 16-01-2026.
    <http://omawww.sat.gob.mx/tramitesyservicios/Paginas/documentos/Anexo_20_Guia_de_llenado_CFDI.pdf>
  - **[catCFDI]** Catálogos del CFDI 4.0 del 20-11-2026 (c_Impuesto, c_TipoFactor, c_TasaOCuota, c_ObjetoImp, c_FormaPago,
    c_MetodoPago, c_UsoCFDI, c_RegimenFiscal).
  - **[IMPLOCAL]** y **[AERO]** Complementos Impuestos Locales y Aerolíneas del SAT.
  - **[LIVA]** Ley del IVA (DOF 12-11-2021): arts. 1, 1-A, 5 y 16. **[RLIVA]** su Reglamento: art. 3.
  - **[CFF]** Código Fiscal de la Federación (DOF 09-04-2026): art. 29-A, fracc. IV, V (inciso f) y VII.
  - **[LISR]** arts. 27 (fracc. III), 28 (fracc. V y XX), 106, 113-J y 116.
  - **[DEC-FRONT]** Decreto de estímulos de la región fronteriza norte y sur, DOF 31-12-2025.
  - **[CFCDMX]** Código Fiscal de la Ciudad de México, arts. 162 a 164 (impuesto sobre hospedaje).
  - **[RMF26]** Resolución Miscelánea Fiscal 2026, compilado con su tercera modificación: regla 3.3.1.7 (combustible con
    monedero electrónico, C-27).
  - **[A7]** Anexo 7 de la RMF 2026 (criterios normativos), criterio 30/IVA/N (las propinas no forman parte de la base del IVA).

**Lo que no se pudo cotejar con su fuente primaria** (2026-11-27) y por eso no se usa como fuente:

- El catálogo **c_ClaveProdServ**: el archivo del SAT (`catCFDI`) no se pudo descargar (la dirección conocida responde 403
  y no se localizó la vigente). Las claves de C-18 están **por confirmar**.
- El Reglamento de la LISR sobre viáticos sin comprobante: no se cotejó, así que ningún criterio lo cita.
- La Ley Federal del Trabajo sobre descuentos al salario (para «descuento por nómina» en C-14): no se cotejó; la
  plataforma solo registra la decisión de la empresa, no dice si procede.

Las firmas de abogados, los blogs y la prensa no se usan como fuente.

Fuera de todo el módulo: Humetría **no calcula impuestos ni decide qué es deducible** para la empresa, no paga ni cobra:
registra solicitudes, aprobaciones, comprobantes y decisiones.

---

## A. Solicitudes y aprobación

### C-01. Dos tipos de solicitud: anticipo y reembolso · Humetría

**Qué hacemos.** Un **anticipo** se pide antes de gastar, con partidas estimadas (categoría y monto); aprobado,
contabilidad libera el dinero y la persona comprueba después lo que gastó de verdad. Un **reembolso** se pide después de
gastar, ya con sus comprobantes, y aprobado se marca como pagado. Toda solicitud lleva motivo, fechas del gasto y, si la
empresa los usa, un proyecto o cliente de su catálogo. Todo es nacional y en pesos mexicanos.

**Por qué.** Son dos momentos distintos del dinero (antes o después del gasto) y cada uno cierra de otra forma: el
anticipo con su comprobación y, si sobra, su devolución (C-15); el reembolso con el pago.

### C-02. Aprueba la línea de mando del organigrama: niveles, umbral y aprobador por persona · Humetría

**Qué hacemos.** La solicitud pasa primero por el jefe directo de la persona según el organigrama y, si la empresa fija
más niveles, por el jefe de ese jefe, y así. Cada empresa decide **cuántos niveles** (1 por omisión) y un **umbral**
opcional: arriba de ese monto se suma un nivel. En un anticipo se compara su total estimado; en el reembolso de un
faltante, el anticipo más el faltante, para que partir el gasto no evite el nivel extra. Como excepción, la empresa puede
fijar quién aprueba los gastos de una persona: reemplaza solo el primer nivel.

**Por qué.** El organigrama ya dice quién responde por quién; armar cadenas a mano para cientos de personas no escala.

### C-03. Plan B: ningún paso se queda sin quien lo resuelva · Humetría

**Qué hacemos.** Cada día, de madrugada (hora de la Ciudad de México), una rutina revisa los pasos abiertos. Si a quien le
toca dejó la cadena, está inactivo, está ausente ese día por una solicitud aprobada de Vacaciones (vacaciones o un permiso;
solo si la empresa usa Vacaciones) o no contestó en los días hábiles que fija la empresa (3 por omisión), la solicitud pasa
al siguiente jefe hacia arriba; sin nadie arriba, pasa directo a contabilidad. Los plazos se cuentan en días hábiles: de
lunes a viernes, sin los días de descanso obligatorio de la LFT.

**Por qué.** Un jefe ausente no puede detener a la gente: si se pidió, es porque ya se gastó o se necesita.

### C-04. Nadie aprueba lo suyo · Humetría

**Qué hacemos.** Quien pidió nunca decide su propia solicitud, ni como jefe ni como contabilidad. Si quien pide es el
último jefe de su cadena, la solicitud pasa a contabilidad; si quien pide es de contabilidad, decide otra persona del
grupo o el dueño. La única excepción es el dueño que pide cuando nadie más aprueba como contabilidad: no hay a quién más
dejársela, así que la decide él en el paso de contabilidad (liberar, rechazar, revisar comprobantes, marcar pagado,
confirmar la devolución o resolver un vencido), le llega el aviso de contabilidad y queda en la bitácora como decisión del
dueño sobre lo suyo.

**Por qué.** Es el control más básico sobre el dinero de la empresa.

### C-05. Contabilidad siempre; el dueño como respaldo · Humetría

**Qué hacemos.** Después de los jefes, **siempre** decide contabilidad; no se puede quitar. Contabilidad es un grupo:
cualquier persona con el permiso «aprueba como contabilidad» decide, la primera que contesta, y la otra ve que ya se
resolvió. En un anticipo interviene dos veces: libera el dinero y, al final, revisa la comprobación. Al liberar registra
cuánto entregó: por omisión lo aprobado, o menos (más de $0 y nunca más de lo aprobado); lo entregado es lo que se
comprueba, se devuelve o se reconoce al cerrar. En un reembolso, una vez. Si nadie más tiene ese permiso, el aviso le llega al dueño; si el paso espera más de los días hábiles de la empresa,
se le avisa al dueño, que puede decidir en lugar de contabilidad. Lo que decide contabilidad, o el dueño en su lugar, queda
en la bitácora. Rechazar exige motivo. Quien pidió ve en qué paso va y quién lo tiene.

**Por qué.** Los jefes aprueban que el gasto tenga sentido; contabilidad, que el dinero y los comprobantes estén en orden.

## B. Comprobantes

### C-06. Con factura: CFDI de ingreso, timbrado, legible y en pesos · Humetría

**Qué hacemos.** Comprobar con factura es subir su XML (obligatorio) y su PDF (opcional). El XML se lee al momento y se
rechaza, con un mensaje claro, si no es un CFDI (versión 3.3 o 4.0), si no es de ingreso (`TipoDeComprobante` = I), si no
trae el timbre fiscal (`TimbreFiscalDigital`), si su moneda no es MXN, si es demasiado grande o si trae declaraciones que
podrían leer otros archivos (DOCTYPE o entidades).

**Por qué.** Solo así se pueden revisar el receptor, el folio y el total (C-07 a C-09). Una nota de crédito o una factura
en otra moneda no comprueba un gasto nacional en pesos.

### C-07. El RFC receptor es el de la empresa · Ley + Humetría

**Qué dice la ley.** Para deducir, un gasto debe «Estar amparad[o] con un comprobante fiscal» [LISR, art. 27, fracc.
III]; los viáticos «deberán estar amparados con un comprobante fiscal» cuando se realicen en territorio nacional [LISR,
art. 28, fracc. V].

**Qué hacemos.** Una factura cuyo RFC receptor no es el de la empresa no se acepta. El RFC se toma del perfil del centro de
trabajo de la persona, porque un centro puede tener su propia razón social.

**Qué es nuestro.** La ley pide el comprobante; que el receptor sea la empresa es la forma en que la plataforma se asegura
de que la factura es de ella y no de la persona. Humetría no decide si el gasto es deducible: eso lo resuelve la empresa.

### C-08. Cada factura se usa una sola vez en la empresa · Humetría

**Qué hacemos.** El folio fiscal (UUID) de un CFDI solo puede comprobar una partida en toda la empresa. Si ya se usó, en la
misma solicitud o en otra, de la misma persona o de otra, se rechaza con «Esta factura ya se usó», también cuando dos
personas la suben al mismo tiempo. Una factura es una partida. La factura de una solicitud rechazada o cancelada queda
libre: ya no comprueba nada, así que se puede usar en otra.

Un gasto por enviar (lo que la persona guarda antes de pedirlo) también aparta su factura para toda la empresa, desde que
la tiene: ninguna partida ni otro gasto por enviar la puede usar mientras espera. Si está en los gastos por enviar de la
misma persona, se le dice que ya está ahí; si está en los de otra, se le dice sin decir de quién: «Esta factura ya está en
los gastos por enviar de otra persona», que si es un error pida a contabilidad que la busque por su folio o UUID, y que solo
esa persona puede quitarla. Lo mismo vale para una foto o un PDF sin factura: el mismo archivo no está en dos gastos de la
empresa, sean partidas o gastos por enviar. Al borrarse el gasto por enviar, su factura queda libre.

**Buscar una factura por su folio.** En Solicitudes, contabilidad (y el dueño, que también aprueba como contabilidad) busca
una factura por su folio fiscal (UUID), escrito con o sin espacios y en mayúsculas o minúsculas; uno que no es un UUID se
rechaza sin buscar nada. La búsqueda dice, con la misma regla que rechaza la factura, solo dónde está: en una solicitud (de
quién, qué tipo es, cómo va y cuál partida, contada como en la revisión, con el enlace a la solicitud), en los gastos por
enviar de una persona (su nombre y desde qué día), o que nadie la tiene y queda libre. Nunca el monto, el emisor, el RFC, la
descripción ni el porqué de pasarse de la política; una factura de otra empresa se contesta igual que una que nadie tiene.
Cada búsqueda queda en la bitácora (`expenses.invoice_looked_up`) con los últimos 4 caracteres del folio y qué encontró
(solicitud, gasto por enviar o nada), nunca el folio completo ni de quién es; cada persona hace hasta 30 por minuto.

**Por qué.** Es la forma más común de cobrar dos veces el mismo gasto.

### C-09. La partida no supera el total de la factura · Humetría

**Qué hacemos.** El monto de la partida puede ser **menor o igual** al total del CFDI (por ejemplo, si la factura trae
consumos personales y solo se reclama una parte); a quien aprueba se le muestra el total de la factura. Mayor que el total
no se acepta. Toda partida es mayor que cero.

**Por qué.** No se puede reclamar más de lo que ampara la factura.

### C-10. El estado ante el SAT informa, nunca bloquea · Humetría

**Qué hacemos.** Después de aceptar el XML, en segundo plano, se consulta el servicio público del SAT con el UUID, el RFC
emisor, el RFC receptor y el total [SAT-Verifica]. Quien aprueba, contabilidad y la persona en su portal ven en la
partida una marca: «Consultando
al SAT» mientras espera respuesta, «Vigente en el SAT», «Cancelada en el SAT», «No está en el SAT» o «El SAT no respondió».
Si el SAT no contesta, se vuelve a intentar sola durante dos días y después se queda en «El SAT no respondió». Si el XML
guardado falta o está dañado, queda en «El SAT no respondió» sin reintentar, porque volver a preguntar no lo arreglaría.
Mientras la consulta al SAT está apagada (o una factura nunca se consultó), la partida no muestra ninguna marca. La
persona ve además lo que se leyó de su factura: el emisor y su RFC, el folio fiscal y el total. El tablero
cuenta las facturas canceladas o no encontradas. La marca **nunca impide** comprobar ni aprobar.

**Por qué.** El SAT puede estar caído o tardar en registrar una factura recién emitida: bloquear por eso detendría a la gente
por algo que no controla. Una factura cancelada sí es una señal que contabilidad debe ver.

### C-11. Sin factura: comprobante en foto o PDF, no deducible, con tope opcional · Ley + Humetría

**Qué dice la ley.** La deducción exige comprobante fiscal [LISR, art. 27, fracc. III] y los viáticos que se realizan en
territorio nacional deben estar amparados con un comprobante fiscal [LISR, art. 28, fracc. V].

**Qué hacemos.** Un gasto sin factura (una propina, un taxi) se comprueba con una foto o un PDF del recibo, obligatorio, y la
partida queda marcada **no deducible**. Un gasto por enviar puede guardarse sin comprobante y completarse después: el
comprobante se exige al pedir el reembolso (C-28). La política puede fijar un tope de gasto sin factura por partida y otro por
solicitud (C-17). El tablero
muestra qué parte de lo comprobado no es deducible.

**Qué es nuestro.** Marcarlo como no deducible es la lectura prudente de la ley: la plataforma no evalúa excepciones ni
decide la deducción de la empresa.

### C-12. Contabilidad revisa comprobante por comprobante · Humetría

**Qué hacemos.** En la comprobación, contabilidad acepta o rechaza **cada comprobante** (con motivo), nunca la solicitud
entera: la solicitud sigue viva. Uno que se pasa del tope de su política lo puede aceptar **hasta el tope** si la política
lo permite (C-21). Un comprobante rechazado regresa a la persona, que lo corrige, lo reemplaza o lo quita;
cuando lo reemplaza, se le avisa a contabilidad que tiene algo que revisar de nuevo. Con
un comprobante rechazado, la solicitud se puede cancelar. Cancelar un anticipo ya entregado que no quedó comprobado completo no
lo cancela: queda **«por devolver»** con lo que no se aceptó, se le avisa a contabilidad y espera a que confirme la
devolución (C-15), y las
facturas que la persona dejó sin aceptar quedan libres; si quedó comprobado completo, se **liquida** sin nada que devolver:
lo aceptado sigue comprobándolo, con sus facturas usadas, y solo se liberan las que no se aceptaron. Lo aceptado de una
solicitud cancelada no cuenta como comprobado en el tablero ni para Humi. Los jefes deciden sobre la solicitud completa y no vuelven a revisar la comprobación.

**Por qué.** Si se pidió es porque ya se gastó o se necesita: rechazar todo por un recibo mal tomado castiga a la persona.

## C. Plazos, vencidos y cierre

### C-13. Plazo para comprobar un anticipo, con recordatorio · Humetría

**Qué hacemos.** La persona tiene los días hábiles que fija la empresa (10 por omisión) después de la última fecha del
gasto para comprobar su anticipo; si el dinero se entregó después de esa fecha, se cuentan desde el día en que se entregó
(en la hora de la Ciudad de México). Tres días hábiles antes de que venza, se le recuerda una sola vez, por correo y por
WhatsApp cuando la empresa y la persona lo tienen encendido (el aviso de la rutina de la madrugada sale a las 8:00). La fecha
de cada comprobante se toma en la hora de la Ciudad de México y no puede ser futura.

Mientras comprueba, en su portal o en la app, cada gasto entra a la lista del anticipo al guardarlo, con su comprobante o
sin él («Falta comprobante»). «Enviar comprobación» se apaga mientras a algún gasto le falte el suyo, y se dice cuántos
faltan; al enviarla se pide el porqué de cada gasto que pase de la política y no lo tenga, todos a la vez (C-17).

Si la persona no gastó nada del anticipo, lo dice en su portal o en la app («No gasté nada», con confirmación) antes de agregar
gastos: queda **«por devolver»** completo hasta que contabilidad confirma la devolución (C-15), y se le avisa por correo.

**Por qué.** Un anticipo sin comprobar es dinero de la empresa en el aire, y con el tiempo cuesta más reunir los recibos.

### C-14. Anticipo vencido sin comprobar: se registra qué se hizo · Ley + Humetría

**Qué dice la ley.** No se paga ISR por «Los viáticos, cuando sean efectivamente erogados en servicio del patrón y se
compruebe esta circunstancia con los comprobantes fiscales correspondientes» [LISR, art. 93, fracc. XVII]. El patrón debe
dar a sus trabajadores, a más tardar el 15 de febrero, constancia y comprobante fiscal del monto total de los viáticos
pagados en el año por los que aplicó esa fracción [LISR, art. 99, fracc. VI].

**Qué hacemos.** Un anticipo que llega a su plazo sin comprobación queda **«vencido sin comprobar»**; también uno cuya
comprobación se envió pero espera a la persona (un comprobante rechazado y ninguno por revisar) cuando pasa su plazo: se le avisa a contabilidad
y aparece en la pestaña «Vencidos» y en el tablero de RH y contabilidad (que suma solo lo que falta por comprobar: lo
entregado menos lo ya aceptado). Contabilidad registra qué se hizo: **devolución**, **descuento por
nómina** o **tratarlo como ingreso de la persona**, y queda en la bitácora. Si la comprobación llega tarde (o la persona reemplaza
el comprobante rechazado), entra a revisión como cualquier otra y deja de estar vencido.

**Qué es nuestro.** La exención de la ley depende de comprobar el viático; por eso la plataforma avisa del anticipo sin
comprobar. Qué hacer con él lo decide la empresa con su asesor: Humetría solo registra la decisión, no calcula el impuesto
ni dice si un descuento procede, y no mueve dinero.

### C-15. Cierre del anticipo: lo que sobra se devuelve, lo que falta se pide como reembolso · Humetría

**Qué hacemos.** Cuando contabilidad acepta el último comprobante, lo comprobado (cada comprobante por lo que se le
reconoció: completo, o su tope si se aceptó hasta el tope, C-21) se compara con lo entregado. Si coincide,
el anticipo se liquida. Si **sobra**, queda **«por devolver»** con lo que se debe hasta que contabilidad confirma la
devolución (queda en la bitácora). Si **falta**, el faltante se pide como un reembolso ligado al anticipo, que pasa por los
jefes (con el umbral del anticipo más el faltante, C-02) y queda aprobado para pagarse, con sus comprobantes ya aceptados.

Lo que pagó la empresa con su tarjeta o su monedero (C-27) no cuenta para lo comprobado: no reduce lo que sobra ni hace un
faltante.

A la persona se le avisa por correo, y por WhatsApp cuando la empresa y la persona lo tienen encendido: cuando debe devolver
(al aceptarse la comprobación con algo que sobra o al cancelar un anticipo entregado que no quedó comprobado completo, C-12),
con lo que debe; cuando su anticipo se liquida, con lo entregado y la forma: **comprobación completa**, **devolución**,
**descuento por nómina** o **registro como ingreso** (las tres últimas, lo que contabilidad registró en un vencido, C-14); y
cuando contabilidad marca pagado su reembolso, con lo pagado (C-01).

**Por qué.** Cada peso entregado termina comprobado, devuelto o reconocido.

### C-16. Bloquear un anticipo nuevo con uno abierto · Humetría

**Qué hacemos.** La empresa decide si una persona puede pedir otro anticipo mientras tiene uno abierto: pedido y
sin resolver (con su jefe o con contabilidad), entregado, en revisión o por devolver. Apagado por omisión. Con el bloqueo encendido, la solicitud se rechaza con su motivo.

**Por qué.** Evita que se acumulen anticipos sin comprobar a nombre de una misma persona.

## D. Política, categorías y activación

### C-17. Topes por categoría, por grupo o nivel de puesto; pasarse no bloquea · Ley + Humetría

**Qué dice la ley.** Para la deducción de viáticos, la ley pone límites diarios, por ejemplo para alimentación «$750.00
diarios por cada beneficiario» en territorio nacional, y excluye los viáticos que se apliquen «dentro de una faja de 50
kilómetros que circunde al establecimiento del contribuyente» [LISR, art. 28, fracc. V].

**Qué hacemos.** La política de gastos fija, opcionalmente, un monto máximo **por partida** en cada categoría, el tope de
gasto sin factura **por partida** y el tope de gasto sin factura **por solicitud**: lo más que pueden sumar los gastos sin
factura de una solicitud. Para ese tope cuentan los gastos sin factura de la solicitud que siguen en pie: no los que
contabilidad rechazó (vuelven a contar si se reemplazan con otro ticket) ni los de una solicitud cancelada o rechazada; una
factura nunca cuenta, ni lo que pagó el monedero de la empresa (C-27), que tampoco se mide contra el tope sin factura por
partida; el tope de su categoría sí le aplica. Se marca la partida sin factura que hace que la suma pase del tope, no las anteriores. En el portal,
al agregar un gasto sin factura se le dice a la persona «hasta $X por gasto sin factura y $Y por solicitud; le quedan $Z»,
y en la revisión contabilidad ve cuánto suma la solicitud sin factura contra su tope. Hay una política de la empresa y otras por grupo de personal o por nivel de puesto; gana la más
específica. Cuando un gasto pasa de la política (el tope de su categoría, el de un gasto sin factura o el de la
solicitud sin factura), el portal le pide a la persona **por qué se pasó**, siempre y como dato obligatorio: en cuanto el
monto escrito pasa del tope, o cuando el servidor lo detecta (una categoría que solo la factura dice); sin el motivo no se
guarda. También vale para lo que se estima en un anticipo. En la comprobación de un anticipo, ningún gasto pide el motivo al
agregarse, con comprobante o sin él (sin él se mide solo contra el tope de su categoría): se marca, guarda el motivo si la
persona lo escribió, y el que falte se pide al enviar la comprobación, el de todos los gastos que pasen de la política a la
vez (C-13). Así lo que el teléfono guardó sin señal siempre llega. El motivo se guarda en la partida, lo ven quien aprueba (el jefe
en su portal y el panel), contabilidad en la revisión y en el caso «Faltó dinero» (donde, sin motivo, se muestra la
descripción) y sale en el CSV; nunca va a los registros del sistema. Reemplazar un comprobante rechazado lo pide si con el nuevo
la partida pasa de la política y no tiene motivo; si ya tenía uno, lo conserva, salvo que se escriba otro. Una política de grupo o de nivel se puede borrar (su gente vuelve a la de la empresa); la de la empresa nunca
se borra, porque es la regla de quien no tiene otra. Pasarse **no bloquea**: la partida se marca «excede la política» y quien aprueba lo ve. Los niveles, el umbral,
los días del plan B, el plazo de comprobación y el bloqueo de anticipos son uno solo por empresa (C-02, C-03, C-13, C-16).

**Qué es nuestro.** Los topes son de la empresa, no de la ley: la política no aplica los límites diarios ni la distancia del
artículo 28, y la distancia de 50 km nunca se evalúa (no hay datos de destino). Los límites diarios de alimentos y de renta de
auto solo se **avisan** a contabilidad junto a cada factura, encendidos por omisión y con un ajuste de la empresa para
apagarlos (C-25); nunca bloquean ni cambian la política. Una empresa que quiera alinear sus topes con ellos los configura.

### C-18. Categorías iniciales y claves del SAT que las sugieren · Humetría

**Qué hacemos.** Cada empresa arranca con cinco categorías, que puede renombrar, archivar o ampliar: Hospedaje, Alimentos,
Transporte, Casetas y gasolina, y Otros. Al leer un CFDI se sugiere la categoría del **concepto de mayor importe** cuya
clave de producto o servicio [c_ClaveProdServ] empieza con el prefijo de alguna categoría en uso (para ese concepto gana el
prefijo más largo; entre dos conceptos del mismo importe, el primero de la factura). Así, una factura de hotel con
Hospedaje por $7,968.28 y Alimentos por $1,000 se sugiere como Hospedaje. Se compara concepto por concepto, no la suma
de los conceptos de cada categoría. Si ninguna categoría conoce ninguna clave de la factura (una de anuncios de Google,
84111506), se sugiere la **única categoría en uso sin prefijos** (Otros); si hay dos o más sin prefijos, o ninguna, no se
sugiere nada y la persona la elige. La persona confirma o corrige. Los prefijos
iniciales son:

| Categoría | Prefijos |
|---|---|
| Hospedaje | 901115 (hoteles, moteles y pensiones), 901118 (cuartos de hotel) |
| Alimentos | 9010 (restaurantes y servicio de comida) |
| Transporte | 7811 (transporte de pasajeros: taxi, autobús, renta de auto) |
| Casetas y gasolina | 1510 (petróleo y destilados: gasolina, diésel), 951116 (vías de tráfico abierto: autopista de peaje) |
| Otros | — |

**Fuente.** Catálogo c_ClaveProdServ del Anexo 20 del CFDI 4.0, cotejado el 2026-11-28 en la copia pública del catálogo
(el archivo del SAT no se pudo descargar). Hospedaje no usa todo 9011 porque incluye centros de conferencias (901116) y
campamentos (901117); casetas no es 9512, que son edificios. Son una sugerencia: nunca deciden solos, y la empresa puede
cambiarlos.

### C-19. Se activa por empresa y por centro de trabajo · Humetría

**Qué hacemos.** Gastos viene en el plan Integral. Dentro de la empresa se elige en qué centros de trabajo está activo: solo
la gente de esos centros lo ve en su portal. Un centro nuevo no lo trae activo. Un centro con solicitudes abiertas no se
apaga (C-22). Si la persona cambia a un centro sin Gastos, solo se bloquea pedir algo nuevo: sigue viendo, comprobando,
corrigiendo y cancelando en su portal lo que ya pidió. Si se apaga para la empresa, las solicitudes abiertas se terminan
desde el panel. Con Gastos apagado en su centro, los gastos por enviar de la persona se congelan (C-28): no se agregan,
cambian, borran ni piden hasta que lo vuelvan a prender, y nada se pierde.

**Por qué.** No toda la plantilla viaja o gasta por la empresa (oficinas sí, operación no, por ejemplo).

### C-22. Un centro con solicitudes abiertas no se apaga · Humetría

**Qué hacemos.** Gastos no se apaga en un centro mientras alguna solicitud de su gente siga abierta: con su jefe o con
contabilidad (por aprobar o por entregar), entregada y por comprobar, en revisión, o aprobada y por devolver o por pagar.
Liquidadas, rechazadas y canceladas no cuentan. El servidor lo rechaza aunque se intente fuera de la pantalla y dice
cuántas hay («tiene 3 solicitudes abiertas. Ciérralas primero.»). En Ajustes, el interruptor de ese centro no se puede
mover: dice cuántas hay y lleva a la pestaña «Abiertas» de Solicitudes, filtrada por ese centro, que junta estas mismas
solicitudes. Cuentan las solicitudes de quien está hoy en el
centro, también si ya se dio de baja; quien se cambió de centro cuenta en el nuevo, porque una solicitud no guarda centro.
Un centro archivado que sigue activo tampoco se apaga con algo abierto.

**Por qué.** Apagar un centro con dinero entregado o un reembolso por pagar deja procesos a medias que nadie ve desde los
ajustes; primero se cierran (decisión de Victor, 2026-11-28).

### C-21. Aceptar hasta el tope: la diferencia la cubre la persona · Humetría

**Qué hacemos.** Cuando un comprobante pasa del tope de su política, contabilidad puede **aceptarlo por el tope** en lugar
de aceptarlo completo o rechazarlo: se reconoce el tope y la diferencia la cubre la persona. El tope es el de la política
de la persona al revisarlo: el de su categoría y, si no trae factura, también el de gasto sin factura, el que sea menor (el
tope por solicitud, C-17, solo marca: no se acepta «hasta» él). Es
un ajuste de cada política («Al pasar el tope, permitir aceptar hasta el tope»), **encendido por omisión**; apagado, solo se
acepta completo o se rechaza, y el servidor rechaza aceptar hasta el tope (422). Un comprobante que no pasa de su tope
(igual al tope tampoco pasa) o sin tope no se acepta así. Se guarda lo reconocido y que fue parcial, queda en la bitácora
(`partial` y lo reconocido) y en los registros. **Lo reconocido es lo que cuenta**: el cierre del anticipo (lo que sobra y
lo que falta, C-15), lo que se paga de un reembolso, el resumen (comprobado, no deducible, grupos, reparto y tendencias),
la columna «Aceptado (MXN)» del CSV y lo que sabe Humi. El correo a la persona dice cuánto se le aceptó de su reembolso.

**Por qué.** Rechazar un gasto legítimo solo porque se pasó castiga a la persona y obliga a pedirlo de nuevo; aceptarlo
completo rompe la política. Reconocer el tope deja claro qué paga la empresa.

**Qué es nuestro.** La ley no dice nada de esto: es una regla de la empresa, como los topes (C-17). Si la política cambia
después de capturar el gasto, cuenta la política vigente al revisarlo.

## E. Datos y privacidad

### C-20. Quién ve qué, y qué sabe Humi · Humetría

**Qué hacemos.** Los gastos son datos identificados (no anónimos). La persona ve las suyas en su portal; su jefe, las de su
gente que le toca decidir. En el panel, ver gastos es de dueño, RH, consulta y Contabilidad; administrarlos (políticas,
categorías, proyectos, centros y exportar a CSV) es de dueño y RH; aprobar como contabilidad, del dueño y de Contabilidad.
Los registros del sistema guardan ids y
conteos, **nunca** el motivo, la descripción, por qué se pasó de la política ni el motivo de rechazo; las decisiones de contabilidad, del dueño en su lugar,
marcar pagado, resolver un vencido, exportar y descargar un comprobante desde el panel quedan en la bitácora. **Humi** solo sabe conteos y montos totales (qué espera,
qué está vencido, lo comprobado del mes por categoría por lo reconocido de cada comprobante, facturas canceladas o no encontradas,
y de las facturas aceptadas del mes cuántas son, el IVA que desglosan, las retenciones por enterar y el impuesto sobre
hospedaje, C-26; de lo comprobado del mes, cuánto pagó la empresa con su tarjeta y con su monedero, C-27), y solo se lo dice a quien puede ver gastos: nunca nombres, motivos, RFC ni folios.
Cuántas decisiones deshizo contabilidad en el mes (C-29) solo se lo dice a quien aprueba como contabilidad. Tampoco busca facturas por su folio
(C-08): eso es solo de contabilidad y el dueño, en el panel.

**Por qué.** Lo que una persona gastó y por qué es información personal: la ve quien la necesita para decidir.

## F. Impuestos de la factura

Fuera de todo el módulo sigue valiendo que Humetría **no calcula impuestos ni decide qué es deducible**: aquí se lee, se
guarda, se muestra y se avisa lo que la factura ya dice. Nada de esta sección bloquea ni rechaza una factura; los rechazos
siguen siendo los de C-06 a C-09.

### C-23. Se leen todos los impuestos de la factura, tal como vienen · Ley + Humetría

**Qué dice la ley.** El CFDI expresa los impuestos trasladados y retenidos [CFF, art. 29-A, fracc. VII]; el IVA se traslada
«en forma expresa y por separado» [LIVA, art. 1]. Los traslados van en un resumen del comprobante con una línea por
impuesto, factor y tasa, ya redondeada, y en cada concepto; las retenciones del resumen solo dicen el impuesto y su importe
[Guía, p. 36 a 41; XSD40]. Los impuestos locales van en el complemento Impuestos Locales, con su nombre en texto libre, y
suman al total [IMPLOCAL; Guía, p. 10]. El complemento de aerolíneas trae la TUA y otros cargos, ya incluidos en los
conceptos [AERO].

**Qué hacemos.** De cada XML (4.0 o 3.3) se lee y se guarda con la partida: versión, serie, folio, subtotal, descuento,
forma y método de pago, uso del CFDI, régimen y código postal del receptor, régimen del emisor, exportación, lugar de
expedición y fecha de timbrado; cada traslado y retención federal del resumen y de cada concepto (impuesto ISR, IVA o IEPS,
factor Tasa, Cuota o Exento, tasa o cuota, base e importe); cada impuesto local con su nombre y su tasa tal como los escribió
el emisor; la TUA y los otros cargos con su código; y de cada concepto su clave, descripción, cantidad, unidad, valor
unitario, importe, descuento, objeto de impuesto y número de identificación. Los montos se guardan en enteros: los del
comprobante en centavos, los de un concepto o una línea de impuestos en millonésimas de peso, y las tasas y cuotas en
millonésimas (0.160000 es 160000). Lo que el lector no entiende (un impuesto o un factor desconocido, un monto que no lo es,
un código demasiado largo) se ignora sin rechazar la factura.

De eso salen las cifras que ve contabilidad, sin recalcular nada desde la tasa: base e IVA al 16, 8 y 0 %, base exenta,
lo no objeto de impuesto, IEPS, ISR, IVA e IEPS retenidos, impuesto sobre hospedaje, otros impuestos locales, TUA, otros
cargos y la propina incluida. Se toma el resumen; los conceptos, solo donde el resumen no lo dice (un CFDI 3.3 no trae base en
su resumen y deja fuera lo exento). La base de una cuota de IEPS nunca se cuenta como dinero. El **impuesto sobre
hospedaje** es el impuesto local cuyo nombre dice «hosped» o «ISH» como palabra, sin distinguir mayúsculas ni acentos; solo
agrupa, y su tasa no se valida por estado. La **propina** es un concepto sin objeto de impuesto (01) cuya descripción dice
«propina».

Todo esto se muestra en Revisión (la tarjeta del comprobante y «ver en grande»): subtotal, descuento, IVA por tasa con su
base, IEPS, retenciones, impuestos locales por su nombre, TUA y otros cargos, forma y método de pago y uso del CFDI con su
nombre del catálogo [catCFDI], y los avisos que apliquen (C-24 y C-25). El portal de la persona no cambia.

**Qué es nuestro.** Guardar y mostrar es ayuda a contabilidad, no contabilidad: si una factura no cuadra o un impuesto es
raro, se avisa (C-24) y lo decide la empresa.

### C-24. Avisos de la factura a contabilidad · Ley + Humetría

**Qué hacemos.** Junto a cada factura, en Revisión y en el CSV de facturas (C-26), contabilidad ve en palabras los avisos que
aplican. Informan; nunca bloquean.

| Aviso | Cuándo | Fuente |
|---|---|---|
| «Pagada en efectivo por más de $2,000.00: no sería deducible.» | Forma de pago 01 y total de más de $2,000.00 | LISR, art. 27, fracc. III |
| «Combustible pagado en efectivo: no sería deducible a ningún monto.» | Gasolina o diésel (15101514, 15101515, 15101505) en efectivo | LISR, art. 27, fracc. III, párr. segundo |
| «Combustible sin número de permiso en la factura.» | Un concepto de combustible sin número de identificación o que no empieza con `PL/` | CFF, art. 29-A, fracc. V, inciso f; Guía, Apéndice 11 |
| «Pago en parcialidades o diferido (PPD): el IVA se acredita con el comprobante de pago.» | Método PPD o forma 99 | LIVA, art. 5, fracc. III; CFF, art. 29-A, fracc. VII, inciso b |
| «Uso del CFDI X, no G03 (gastos en general).» o «Factura sin efectos fiscales (uso S01).» | Uso distinto de G03 | catCFDI, c_UsoCFDI |
| «Trae retenciones: la empresa debe enterarlas, y se paga el total, no el subtotal más el IVA.» | Retenciones federales o locales | LIVA, art. 1-A; RLIVA, art. 3; LISR, arts. 106, 113-J y 116 |
| «Emisor en RESICO: una persona moral debía retenerle el 1.25 % de ISR.» | Régimen del emisor 626 sin retención de ISR | LISR, art. 113-J |
| «Sin IVA desglosado: esta factura no deja IVA acreditable.» | Ningún IVA trasladado mayor que cero y algún concepto sin impuestos | LIVA, art. 5, fracc. II |
| «IVA de 8 % (región fronteriza).», con «fecha posterior al fin del estímulo» después del 31-12-2026 | Un traslado de IVA a 0.080000 | catCFDI; DEC-FRONT |
| «Hospedaje sin impuesto sobre hospedaje en la factura.» | Un concepto de hospedaje (901115, 901118, C-18) sin impuesto local de hospedaje | CFCDMX, arts. 162 a 164 (en la CDMX) |
| «Propina incluida en la factura: no causa IVA.» | Una propina en la factura (C-23) | A7, criterio 30/IVA/N |
| «Factura en versión 3.3: la vigente es la 4.0.» | Versión 3.3 | XSD40 (el estándar vigente del Anexo 20) |
| «Las sumas de la factura no cuadran con su total.» | Subtotal − descuento + trasladados − retenidos + locales difiere del total en más de un centavo | Guía, p. 10 |
| «Boleto con TUA y cargos de aerolínea (informativo).» | Trae el complemento de aerolíneas | AERO |

El régimen y el código postal del receptor no se comparan con los de la empresa: Humetría no los guarda. El RFC sí, y una
factura a otro RFC se rechaza (C-07).

**Qué es nuestro.** Los textos y cuándo salen son de la plataforma: dicen lo que la ley pide o lo que la factura trae, sin
decidir la deducción.

### C-25. Topes de la ley del ISR, como aviso · Ley + Humetría

**Qué dice la ley.** De los viáticos en el país se deducen, para alimentación, hasta «$750.00 diarios por cada beneficiario»
y, para renta de automóviles, hasta $850.00 diarios [LISR, art. 28, fracc. V]. De los consumos en restaurantes no es
deducible «El 91.5%» fuera de viáticos, y la diferencia solo si se pagó con tarjeta o monedero [LISR, art. 28, fracc. XX].

**Qué hacemos.** Con el ajuste «Topes de la ley del ISR» de Ajustes › Reglas, **encendido por omisión** (decisión de Victor,
2026-11-29), contabilidad ve:

- En cada factura de un día de una solicitud cuyos alimentos (conceptos 9010, sin la propina, menos su descuento, antes de
  IVA) suman más de $750.00: «Alimentos de ese día por $X: la ley del ISR deduce hasta $750.00 diarios por persona.» Igual
  con la renta de auto (78111808) y $850.00. Cuentan las facturas de la solicitud aún reclamadas (ni rechazadas ni anuladas)
  del mismo día del gasto; $750.00 exactos no pasan.
- En una factura de restaurante (901015): «Consumo en restaurante: fuera de viáticos solo se deduce el 8.5 %, y pagado con
  tarjeta.»

Apagado, no se dicen. Solo avisa: nunca bloquea, no cambia la política ni lo que se acepta.

**Qué es nuestro.** El día y la solicitud son la forma de agrupar de la plataforma (la ley habla por beneficiario y día; dos
solicitudes de la misma persona el mismo día no se suman). No se evalúa si el gasto se acompañó del comprobante de hospedaje
o transporte, ni el límite en el extranjero (Gastos es solo en pesos), ni la distancia de 50 km.

### C-26. «Facturas para contabilidad» y lo que sabe Humi de los impuestos · Humetría

**Qué hacemos.** Desde el Resumen, quien administra Gastos descarga «Facturas para contabilidad», con los mismos filtros del
tablero: un renglón por factura aún reclamada del periodo (ni rechazada ni anulada, así cada factura sale una vez, C-08),
con UUID, versión, fecha, serie, folio, RFC, nombre y régimen del emisor, uso, forma y método de pago, moneda, subtotal,
descuento (vacío si la factura no trae), base e IVA al 16, 8 y 0 %, base exenta, no objeto de impuesto, IEPS, totales de
trasladados y retenidos federales, ISR, IVA e IEPS retenidos, impuesto sobre hospedaje, otros locales, retenciones locales,
TUA, otros cargos, propina, permiso de combustible, total, los avisos en palabras separados por «;», el detalle de lo que no
cabe en una columna (otra tasa o una cuota de IEPS), con qué se pagó (C-27), el estado y la solicitud. Montos con punto y dos decimales, sin miles.
Igual que el CSV del tablero: sin fórmulas, en la bitácora antes del primer renglón y en los registros al final, y nunca
la persona, la descripción ni por qué se pasó. El CSV del tablero no cambia, salvo su columna «Forma de pago» (C-27).

Humi sabe, de las facturas aceptadas del mes, cuántas son, el IVA que desglosan (16 y 8 %), las retenciones por enterar
(federales y locales) y el impuesto sobre hospedaje. Son de cada factura entera, como la dice su CFDI: no se prorratean por lo
que la partida reclama de ella. No dice si el IVA es acreditable: eso depende de que se cumpla la ley (LIVA, art. 5).

**Por qué.** Contabilidad registra por factura, no por partida, y una herramienta de gastos le ahorra capturar lo que el
SAT ya puso en el XML (decisión de Victor, 2026-11-29).

## G. Forma de pago

### C-27. Cada gasto dice cómo se pagó; lo que pagó la empresa no se le debe a la persona · Ley + Humetría

**Qué dice la ley.** Para deducir, los pagos de más de $2,000.00 se hacen con transferencia, cheque nominativo, tarjeta de
crédito, débito o servicios, o monedero electrónico autorizado [LISR, art. 27, fracc. III; resumido en investigación §4.1]. La
forma de pago del CFDI es la que recibió quien lo emite; 04 es tarjeta de crédito y 28 tarjeta de débito [Guía, p. 6 y 7;
catCFDI, c_FormaPago]. Con monedero electrónico autorizado, la gasolinera no emite CFDI por cada carga: la deducción se
hace con el CFDI y el estado de cuenta del emisor del monedero [RMF26, regla 3.3.1.7; investigación §3].

**Qué hacemos.** Al agregar lo que gastó de su anticipo, la persona dice cómo lo pagó: **con su dinero o el anticipo** (por
omisión, como hasta ahora), **con la tarjeta de la empresa** o **con el monedero de la empresa**. Un reembolso siempre es su
dinero. Lo que pagó la empresa:

- **No se le debe a la persona.** No cuenta para lo comprobado del anticipo, lo que sobra, lo que se devuelve, el faltante
  que se reembolsa («Faltó dinero»), lo vencido ni lo que falta devolver (C-14, C-15); en el portal y en el cuadre de la
  revisión se muestra aparte, «Pagó la empresa».
- **Sí es gasto de la empresa.** Cuenta como comprobado en el tablero, sus grupos y tendencias, en los dos CSV y para Humi,
  por lo que se reconoció de cada comprobante.
- **Se revisa como cualquier otro.** Contabilidad lo acepta o lo rechaza (C-12), y el tope de su categoría le aplica (C-17).

Con **tarjeta de la empresa**, el gasto lleva su factura como cualquier otro; si la forma de pago del CFDI no es 04 ni 28 (o
no la dice), contabilidad ve el aviso «Pagado con la tarjeta de la empresa, pero la factura dice forma de pago …» en la
revisión y en «Facturas para contabilidad»; solo informa. Con **monedero de la empresa**, se comprueba con la foto del ticket,
**no cuenta contra los topes sin factura** (C-17) y contabilidad lo ve marcado «Monedero de la empresa: concíliese con el
estado de cuenta» en la revisión y en el CSV del tablero. El aviso A2 (combustible pagado en efectivo, C-24) se sigue leyendo
de la factura, como siempre. El CSV del tablero suma la columna «Forma de pago» y el de facturas la columna «Pagado con».
Humi sabe, de lo comprobado del mes, cuánto pagó la empresa con su tarjeta y con su monedero, solo el monto.

**Qué es nuestro.** La ley no dice de quién debe ser la tarjeta en viáticos (investigación §4.1): la plataforma no decide si
el pago con la tarjeta de la persona cumple la fracc. III, solo registra cómo se pagó. No concilia el estado de cuenta del
monedero: lo marca para que contabilidad lo haga.

**Por qué.** Hay empresas con tarjeta empresarial (cargan y facturan a nombre de la empresa) y otras con monedero electrónico
(sin factura por carga, la empresa recibe el estado de cuenta); en las dos, contar ese dinero en el anticipo le haría deber
a la persona lo que no recibió (decisión de Victor, 2026-11-29).

## H. Gastos por enviar

### C-28. Gastos por enviar: se guardan en el servidor y solo los ve la persona · Humetría

**Qué hacemos.** La persona guarda lo que gastó antes de pedirlo, en «Por enviar»: categoría (si no la elige, la que dice su
factura), monto, día (nunca después de hoy) y una descripción opcional, **con o sin comprobante**; uno sin comprobante se
completa después. Desde que lo guarda con su factura o su ticket, lo aparta para toda la empresa (C-08). Si pasa del tope
de su categoría, o un ticket pasa del tope sin factura, se marca y puede decir por qué; nunca se rechaza por eso (C-17).
Guarda hasta 50. Solo los ve ella: ni su jefe, ni contabilidad, ni Humi, ni el CSV; contabilidad sabe de quién es un gasto
por enviar solo cuando busca el folio de su factura (C-08), y queda en la bitácora. Con Gastos apagado en su centro se
congelan (C-19). Cada gasto lleva el identificador que le dio su teléfono: si lo manda dos veces (se perdió la respuesta), se
guarda una sola vez, y si ya lo había pedido, se le dice en qué solicitud está. Al borrarlo, su factura y su ticket quedan
libres. Pide el reembolso de 1 a 20 a la vez, en una solicitud: cada gasto se revisa otra vez al enviarlo (que tenga su
comprobante, que su categoría siga en uso, que su factura sea de la empresa de su centro de hoy, C-07, y que nadie más la
tenga) y con la política vigente, contando el tope sin factura de la solicitud del día más viejo al más nuevo; el que pase
pide su porqué (C-17). Si alguno no puede ir, se le dicen todos a la vez y no se envía ninguno. Un gasto también se puede
pasar a su anticipo entregado, con sus mismos archivos y su factura; si pasa de la política, con comprobante o sin él, no
se le pide el porqué al pasarlo: guarda el que la persona escribió, y el que falte se pide al enviar la comprobación (C-17).

**Cuánto se guardan.** Un gasto que la persona no cambia en 90 días se borra con sus archivos, y su factura y su ticket
quedan libres. Se le avisa una sola vez, 7 días antes, por correo y por WhatsApp (cuando la empresa la alcanza ahí; el aviso
sale a las 8:00 y no dice qué gastos son); si lo pide o lo cambia, se queda. Si la persona se da de baja, quien administra la
organización (RH) y contabilidad reciben un correo con su nombre, cuántos gastos tenía, el total y el día en que se borran,
sin descripciones ni comprobantes; se borran 30 días después del día de la baja, nunca antes de 7 días después de ese
correo, y si la reactivan antes, se quedan. Mientras Gastos esté apagado en la empresa o en el centro de la persona no se
avisa ni se borra nada; al volver a prenderlo, el aviso sale otra vez y nada se borra sin sus 7 días.

**Por qué.** Lo que se captura en el momento (el taxi del aeropuerto) no se pierde al cerrar la página o al quedarse sin
señal, y la persona lo pide cuando junta lo del viaje (decisiones de Victor, 2026-12-11). Lo que nadie va a pedir no se
guarda para siempre: el aviso le da tiempo a la persona de pedirlo, y el de la baja, a la empresa de tomarlo en cuenta en el
finiquito (decisiones de Victor, 2026-12-11).

## I. Deshacer una decisión de contabilidad

### C-29. Contabilidad deshace sus decisiones con un motivo, dentro del plazo de la empresa · Humetría

**Qué hacemos.** Contabilidad (permiso `approve-expenses-accounting`) puede deshacer una decisión suya desde la solicitud en
el panel. Siempre pide un motivo (de 5 a 500 caracteres), que queda en el historial del panel con el nombre de quien la
deshizo, la hora y el día en que se había decidido. Se puede deshacer:

- **La revisión de un comprobante** (aceptado, aceptado hasta el tope o rechazado): vuelve a «Por revisar», sin lo
  aceptado ni el motivo de rechazo, mientras el reembolso no esté pagado ni el anticipo cerrado. Si la solicitud ya estaba
  aprobada (lista para pagar o por devolver) o era un anticipo cerrado con su comprobación completa, vuelve a «En
  revisión». Un anticipo cerrado con devolución, por nómina, por cancelación o con un reembolso por lo que se pasó ya no se
  reabre por un comprobante: primero se deshace la devolución, si la hubo.
- **El pago de un reembolso** y **la devolución confirmada de un anticipo**: la solicitud vuelve a «Aprobada» (por pagar o
  por devolver).
- **La entrega de un anticipo**, mientras la persona no haya empezado a comprobarlo ni esté vencido: vuelve a contabilidad.
- **El rechazo de un anticipo** que hizo contabilidad (nunca el de un jefe): vuelve a contabilidad con lo que se pidió por
  adelantado, salvo que la regla de anticipos abiertos bloquee porque la persona ya tiene otro.

Cada una regresa al paso anterior solo si nada más pasó después; deshacer nunca cierra ni liquida nada, y el plazo de los
días de la solicitud vuelve a contar desde hoy. **Nadie más deshace**: el jefe no deshace su aprobación; el dueño deshace
solo porque también aprueba como contabilidad (queda marcado en la bitácora), y nadie deshace nada de su propia solicitud,
ni el dueño que la decidió solo. Lo que se resolvió de un
anticipo vencido (C-15) no se deshace. Dos clics a la vez deshacen una sola vez.

**El plazo.** Se pone en Reglas › Contabilidad: sin límite (por omisión) o hasta un número de días hábiles (de 1 a 365)
desde la decisión, contados en días hábiles de la Ciudad de México, el último incluido, con la regla vigente.

**Es interno.** La persona no recibe ningún aviso (ni correo, ni WhatsApp, ni push), y si el aviso de la decisión no había
salido, ya no sale; nunca ve el motivo. Solo contabilidad, y nunca en su propia solicitud, ve lo que se puede deshacer, el
historial con sus motivos y la aprobación deshecha marcada; para nadie más existe. La bitácora guarda
`expenses.decision_undone` con la persona, el tipo y si fue el dueño, y el log solo ids: nunca el motivo. Humi le dice a
contabilidad cuántas decisiones deshizo en el mes, sin qué, de quién ni por qué (C-20).

**Por qué.** Contabilidad se equivoca (un tope, un pago marcado antes de la transferencia) y hoy no tiene cómo regresarlo
sin pedir ayuda. Lo que se deshace es su propio trabajo, por eso es interno: la persona solo ve el resultado final. El
motivo y el plazo dejan rastro y un límite que la empresa decide (plan revisado de «Deshacer», 2026-12-14).

## Historial

- Versión 1 (2026-11-27): primera versión, con el módulo.
- Versión 2 (2026-11-28): C-21, aceptar hasta el tope, configurable por política (decisión de Victor); C-12, C-15 y C-20
  cuentan lo reconocido.
- Versión 3 (2026-11-28): C-22, un centro con solicitudes abiertas no se apaga (decisión de Victor); C-19 ya no dice que
  apagar un centro deja terminar lo abierto.
- Versión 4 (2026-11-28): C-18, una factura sin clave conocida se sugiere en la única categoría sin prefijos (Otros);
  C-22, la pestaña «Abiertas» de Solicitudes; C-11, C-17 y C-21, el tope sin factura por solicitud; C-17 y C-20, por qué
  se pasó de la política.
- Versión 5 (2026-11-29): C-23 a C-26, los impuestos de la factura (lectura, avisos, topes del ISR como aviso y el CSV de
  facturas); C-17 avisa los límites diarios en lugar de no aplicarlos; C-20, lo que Humi sabe de los impuestos.
- Versión 6 (2026-11-29): C-27, cómo se pagó cada gasto (decisión de Victor); C-15, C-17, C-20 y C-26 dicen lo que cambia
  con ella.
- Versión 7 (2026-11-30): C-13, los avisos a la persona y a su jefe (le toca responder, rechazada, anticipo liberado,
  reembolso aprobado, comprobación por vencer o vencida, comprobante rechazado) salen por correo y por WhatsApp cuando la
  empresa y la persona lo tienen encendido; los de la rutina de la madrugada esperan a las 8:00.
- Versión 8 (2026-11-30): C-15, la persona recibe aviso, por correo y por WhatsApp, cuando debe devolver (también al
  cancelar debiendo), cuando su anticipo se liquida (con la forma: comprobación completa, devolución, descuento por nómina o
  registro como ingreso) y cuando su reembolso se marca pagado.
- Versión 9 (2026-12-12): C-08, un gasto por enviar aparta su factura y su foto o PDF para toda la empresa, y el aviso no
  dice de quién; C-28, los gastos por enviar (con o sin comprobante, solo los ve la persona; se piden de 1 a 20, revisados otra vez al enviarlos, o se pasan al anticipo entregado); C-11, el comprobante se exige
  al pedir el reembolso; C-19, con Gastos apagado en su centro se congelan; C-13, en la comprobación un gasto se agrega sin
  comprobante y «Enviar comprobación» lo exige, con el porqué del tope; C-17, ese porqué se pide al enviar la comprobación,
  y también al reemplazar un comprobante rechazado (decisiones de Victor).
- Versión 10 (2026-12-12): C-28, cuánto se guardan los gastos por enviar: 90 días sin cambios, con aviso a la persona 7
  días antes; de quien se da de baja, aviso a RH y a contabilidad (nombre, cuántos, total y día) y borrado a los 30 días de
  la baja; nada se borra mientras Gastos esté apagado (decisiones de Victor).
- Versión 11 (2026-12-12): C-17, en la comprobación de un anticipo ningún gasto pide su porqué al agregarse, tenga o no
  comprobante: se pide al enviar la comprobación (decisión P14 de Victor).
- Versión 12 (2026-12-12): C-28, pasar un gasto de «Por enviar» al anticipo tampoco pide su porqué, tenga o no
  comprobante: se pide al enviar la comprobación (decisión P14 de Victor).
- Versión 13 (2026-12-12): C-08, contabilidad y el dueño buscan una factura por su folio y saben en qué solicitud y
  partida está, en los gastos por enviar de quién y desde cuándo, o que nadie la tiene, con la búsqueda en la bitácora; el
  aviso a quien la quiere usar dice que solo esa persona puede quitarla. C-28, contabilidad sabe de quién es un gasto por
  enviar solo cuando busca su folio, y queda en la bitácora. C-20, Humi no ve folios ni nombres (decisiones de Victor).
- Versión 14 (2026-12-14): C-29, contabilidad deshace sus decisiones (la revisión de un comprobante, el pago, la devolución
  confirmada, la entrega y su rechazo de un anticipo) con un motivo y dentro del plazo en días hábiles que fija la empresa;
  es interno: la persona no recibe aviso ni ve el motivo. C-20, Humi le dice a contabilidad cuántas deshizo en el mes
  (plan revisado de «Deshacer»).

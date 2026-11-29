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
partida queda marcada **no deducible**. La política puede fijar un tope de gasto sin factura por partida y otro por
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
(en la hora de la Ciudad de México). Tres días hábiles antes de que venza, se le recuerda por correo, una sola vez. La fecha
de cada comprobante se toma en la hora de la Ciudad de México y no puede ser futura.

Si la persona no gastó nada del anticipo, lo dice en su portal («No gasté nada», con confirmación) antes de agregar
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
factura nunca cuenta. Se marca la partida sin factura que hace que la suma pase del tope, no las anteriores. En el portal,
al agregar un gasto sin factura se le dice a la persona «hasta $X por gasto sin factura y $Y por solicitud; le quedan $Z»,
y en la revisión contabilidad ve cuánto suma la solicitud sin factura contra su tope. Hay una política de la empresa y otras por grupo de personal o por nivel de puesto; gana la más
específica. Cuando un gasto pasa de la política (el tope de su categoría, el de un gasto sin factura o el de la
solicitud sin factura), el portal le pide a la persona **por qué se pasó**, siempre y como dato obligatorio: en cuanto el
monto escrito pasa del tope, o cuando el servidor lo detecta (una categoría que solo la factura dice); sin el motivo no se
guarda. También vale para lo que se estima en un anticipo. El motivo se guarda en la partida, lo ven quien aprueba (el jefe
en su portal y el panel), contabilidad en la revisión y en el caso «Faltó dinero» (donde, sin motivo, se muestra la
descripción) y sale en el CSV; nunca va a los registros del sistema. Reemplazar un comprobante rechazado no lo pide: la
partida conserva el que tenía. Una política de grupo o de nivel se puede borrar (su gente vuelve a la de la empresa); la de la empresa nunca
se borra, porque es la regla de quien no tiene otra. Pasarse **no bloquea**: la partida se marca «excede la política» y quien aprueba lo ve. Los niveles, el umbral,
los días del plan B, el plazo de comprobación y el bloqueo de anticipos son uno solo por empresa (C-02, C-03, C-13, C-16).

**Qué es nuestro.** Los topes son de la empresa, no de la ley: Humetría no aplica los límites diarios ni la distancia del
artículo 28 (no lleva gasto por día ni por destino). Una empresa que quiera alinear sus topes con ellos los configura.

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
desde el panel.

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
qué está vencido, lo comprobado del mes por categoría por lo reconocido de cada comprobante, facturas canceladas o no encontradas), y solo se lo dice a quien
puede ver gastos: nunca nombres, motivos, RFC ni folios.

**Por qué.** Lo que una persona gastó y por qué es información personal: la ve quien la necesita para decidir.

## Historial

- Versión 1 (2026-11-27): primera versión, con el módulo.
- Versión 2 (2026-11-28): C-21, aceptar hasta el tope, configurable por política (decisión de Victor); C-12, C-15 y C-20
  cuentan lo reconocido.
- Versión 3 (2026-11-28): C-22, un centro con solicitudes abiertas no se apaga (decisión de Victor); C-19 ya no dice que
  apagar un centro deja terminar lo abierto.
- Versión 4 (2026-11-28): C-18, una factura sin clave conocida se sugiere en la única categoría sin prefijos (Otros);
  C-22, la pestaña «Abiertas» de Solicitudes; C-11, C-17 y C-21, el tope sin factura por solicitud; C-17 y C-20, por qué
  se pasó de la política.

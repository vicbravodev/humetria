# Criterios de aplicación de la reforma de jornada y registro electrónico en Humetría

Versión 0.24 · 17 de diciembre de 2026 · Base: Decreto DOF 01/05/2026 que reforma la Ley Federal del Trabajo
«en materia de reducción de la jornada laboral» (texto literal en [`fuentes/`](fuentes/README.md)).

Este documento explica **cómo aplica Humetría la reforma y por qué**. Manda sobre cualquier otro documento del
repositorio en cuanto a su interpretación: si el código o un diseño lo contradicen, se corrige el código o el diseño, o
se actualiza este documento con su justificación.

> **Estado: aprobado** por el usuario el 2026-11-07 (incluidos 2.8 y 7.1). La STPS **publicó** el 2026-12-16 las
> «Disposiciones de carácter general que determinan el ámbito de aplicación y excepción del Registro Electrónico de la
> Jornada Laboral» (DOF 16/12/2026; texto en [`fuentes/`](fuentes/README.md); su trazado contra Humetría, en la sección 9).
> Entran en vigor el 1 de enero de 2027 y obligan por tamaño de empresa (grandes el 1 de mayo de 2027). **Hasta que el
> trabajo de la sección 9 llegue a producción, el sistema sigue suponiendo que todas las personas trabajadoras registran su
> jornada** (la lectura más estricta, 1.2) y guarda las reglas como datos configurables. Las páginas públicas dicen la fecha
> como «entra en vigor»; la multa del art. 994-IV Bis aplica a quien la STPS determine como obligado. Aprobado por el
> usuario el 2026-11-17.

Cada criterio indica su **tipo**: **Norma** (lo dice la ley), **Interpretación** (la ley no lo resuelve y Humetría
adopta la lectura más apegada al texto) o **Humetría** (va más allá de la ley para que el registro sea defendible).

## 1. Qué exige la ley

**1.1 Registro electrónico de la jornada** · Norma · LFT art. 132-XXXIV (adicionado)

> «Registrar de manera electrónica la jornada laboral de cada persona trabajadora, incluyendo el horario de inicio y
> finalización; así como proporcionarlo a la autoridad cuando se le requiera.»

Humetría registra cada jornada con hora de inicio y de fin, y arma el reporte para la autoridad (criterio 6).

**1.2 Ámbito y excepciones: las define la STPS** · Norma · art. 132-XXXIV, párrafo segundo; transitorio quinto

> «La Secretaría del Trabajo y Previsión Social expedirá las disposiciones de carácter general que determinen el ámbito
> de aplicación y excepción a la obligación [...]» · «[...] entrarán en vigor a partir del 1 de enero de 2027.»

La ley **no excluye** al personal de confianza, a quien trabaja a distancia ni a las empresas pequeñas. Mientras la STPS
no publique las reglas, Humetría no excluye a nadie. El sistema guarda, por empresa, **qué grupos registran y cómo**
(criterio 4), de modo que una excepción de la STPS se aplica cambiando una política, no el código.

**1.3 El registro «hará prueba plena si se acredita que fue acordado»** · Norma · art. 132-XXXIV, párrafo tercero

> «El contenido del registro electrónico hará prueba plena si se acredita que fue acordado entre la persona
> trabajadora y empleadora.»

Es la frase que más pesa en el diseño. El registro solo vale como prueba plena si se puede **demostrar el acuerdo**.
Humetría lo hace con dos evidencias (criterio 5): la **aceptación** de la persona antes de su primera marca (5.1), firmada
con su llave o, en la tableta del centro, con su gafete y su PIN, con el texto aceptado y su versión, y la **conformidad
semanal** del registro (5.2).

**1.4 Multa** · Norma · art. 994-IV Bis: de 250 a 5,000 UMA a la persona empleadora que incumpla el 132-XXXIV.

## 2. Qué calcula Humetría sobre la jornada

**2.1 Jornada ordinaria semanal máxima, por año** · Norma · art. 59 y transitorio segundo

48 h en 2026, 46 en 2027, 44 en 2028, 42 en 2029 y 40 en 2030, «a partir del 1 de enero del año que corresponda».
Es una **tabla por año**, no una constante. Una semana (de lunes a domingo, 5.2) que cruza el 1 de enero toma los límites del año de su
**domingo**: el máximo ordinario menor, la lectura más favorable a la persona trabajadora (art. 18). Así, la semana del lunes
28 de diciembre de 2026 al domingo 3 de enero de 2027 ya se cuenta con 46 h y el tope de horas extra de 2027.

**2.2 Jornada diaria máxima** · Norma · art. 61: 8 h diurna, 7 h nocturna, 7.5 h mixta.

**2.3 Horas extra** · Norma · art. 66 y transitorio cuarto

> «El trabajo extraordinario no excederá de doce horas en una semana, las cuales podrán distribuirse en hasta cuatro
> horas diarias, en un máximo de cuatro días en ese periodo.» Se paga «un cien por ciento más».

Tope semanal de horas extra por año (transitorio cuarto): 9 en 2026 y 2027, 10 en 2028, 11 en 2029, 12 en 2030. Humetría
avisa cuando una persona se acerca o rebasa: el tope semanal del año, 4 horas extra en un día, 4 días con extras en la
semana. Los topes **legales** son de la ley y no se configuran por empresa ni por centro: rebasarlos no se bloquea, se
registra, se paga y se avisa. Rebasar el tope semanal del año enciende su propia bandera desde el primer minuto, no solo cuando el
triple pasa de 4 h (2.4). Una marca sin conexión cuenta para las horas extra y los topes con su hora contada (3.3.1), también
mientras está por verificar.

*Tope interno* · Humetría · decisión del dueño, 2026-12-04 · la empresa puede añadir un **tope interno semanal** de horas
extra, en horas enteras de 1 al tope legal del año en curso (igual o menor), apagado por omisión. Una semana lo rebasa
cuando su extra pasa del tope (6:00 con tope de 6 no; 6:01 sí). **Solo avisa**, con un tono distinto al aviso legal: no
bloquea marcas, no va al reporte para la autoridad (6.1) ni a Mi semana (8.1), y no cambia los avisos legales ni el pago
doble y triple. Se lee con su valor de hoy, también en semanas pasadas; un centro puede tener el suyo (4.1).

**2.4 Tiempo extra que rebasa el tope: triple** · Norma · art. 68

> «[...] no podrá ser mayor de cuatro horas a la semana y obliga a la persona empleadora a pagar un doscientos por
> ciento más [...]» · «La suma de las jornadas ordinaria y extraordinaria, en ningún caso podrá ser mayor a doce horas
> diarias.»

**2.5 Día de descanso y prima dominical** · Norma · art. 69 («por cada seis días de trabajo [...] por lo menos, un día
de descanso con goce de salario íntegro») y art. 71 (prima dominical de «un veinticinco por ciento, por lo menos»).
Un horario se guarda solo con **al menos un día de descanso** (0 horas) a la semana: el formulario rechaza uno de siete días
de trabajo. Humetría no calcula montos: el reporte para la autoridad (6.1) y su CSV señalan cada **domingo trabajado** («Trabajó en
domingo (prima dominical, art. 71)»), sea o no su día de descanso, para que RH pague la prima. Se juzga por los minutos
trabajados en cada **día natural** (en la zona en que se lee cada tramo: la de su centro, o la del centro donde marcó fuera de
su centro; en un centro habilitado, la de su centro base, 2.6), no por el día en que empezó la jornada: un turno del
sábado a las 22:00 al domingo a las 06:00 trabajó en domingo y su fila lo señala; uno que termina a las 00:00 en punto o una
pausa que cruza la medianoche no. Lo mismo vale para el festivo trabajado (2.9). Las horas de ese día se cuentan como dice 2.9.

**2.6 Distribución del horario por acuerdo** · Norma · art. 58, segundo párrafo: la jornada «podrá ser distribuida de
común acuerdo». El horario de cada persona es un dato propio, no uno por empresa.

*Vigencia del horario* · Humetría · decisión del dueño, 2026-11-23 · el horario de una persona **tiene fecha de inicio** y
un horario nuevo **no borra el anterior**: cada día se calcula con el horario vigente ese día (el último que empezó en esa
fecha o antes). Así el reporte para la autoridad de un periodo pasado da lo mismo hoy que dentro de un año, aunque el
horario cambie después. RH elige la fecha de inicio (hoy por omisión, en el calendario de la empresa); puede ser una fecha
pasada, para corregir un registro, y entonces la bitácora guarda el horario que regía ese día y el que quedó. Un horario **no puede empezar** dentro de una semana que la persona ya confirmó u objetó, ni antes de ella (cambiaría lo
que firmó y el reporte de esas semanas); la primera fecha posible es el lunes siguiente a la última semana confirmada u
objetada, y las semanas sin responder sí se pueden corregir. Un lote de personas empieza todo en una sola fecha. Los
horarios que existían antes de las fechas de inicio valen «desde siempre». Un día anterior al primer horario de una persona
no tiene horario (se cuenta como quien no lo tiene: 8 h diarias y el domingo de descanso). Un turno que cruza la medianoche el día del
cambio pertenece al día en que empezó, y se lee con el horario de ese día. **Fuera de la vigencia**, por ahora: la
tolerancia de retardo y la política de la empresa (4.1), que se leen siempre con su valor de hoy. El tipo de turno de una
semana con cambio a mitad se toma del horario vigente su domingo, y fija el máximo ordinario de cada día de esa semana (2.9).

*Quien marca en varios centros* · Humetría · decisión del dueño, 2026-12-02 · el horario es de la persona, no del centro:
marcar en otro centro (4.2, «Personas que marcan en varios centros») no cambia lo programado. Sus días y semanas se cuentan
**en la zona horaria de su centro base**. *Justificación:* una sola zona para sus días evita que una visita parta un día o
una semana en dos relojes, y el centro base es el que su expediente ya dice.

*Comida* · Norma e interpretación · decisión del dueño, 2026-12-09 · art. 58: la jornada es el tiempo en que la persona
está a disposición del patrón; art. 63: en jornada continua hay un descanso de media hora por lo menos; art. 64: si la
persona no puede salir del lugar donde trabaja durante el reposo o la comida, ese tiempo cuenta como tiempo efectivo. La
Segunda Sala (2a./J. 84/2007, contradicción de tesis 50/2007-SS) dice que la media hora de la jornada continua forma parte de
la jornada y se paga, «independientemente de que ese lapso se disfrute dentro o fuera del centro de trabajo»; un colegiado
(II.1o.T. J/42, registro 162106) llama discontinua a la jornada cuyo descanso pasa de una hora y en la que la persona puede
retirarse. RH puede fijar en el horario los **minutos de comida** de cada día laborable (de 0 a 240) y **cómo cuentan**:
*jornada continua* (cuentan hasta 30 minutos de las pausas, se salga o no; la opción por omisión), *no puede salir* (cuentan
todas las pausas, art. 64) o *jornada discontinua* (no cuentan; solo con más de 60 minutos de comida, porque con una hora o
menos la jornada es continua). Las horas del día en el horario son las **trabajadas** e incluyen la parte de la comida que
cuenta: entrar a las 9:00 y salir a las 18:00 con una hora continua son 8 h 30 min. Lo trabajado se calcula con las pausas
**marcadas**, no con la comida acordada: el tiempo entre marcas sin pausas más la parte de ellas que dice la regla; una pausa en
curso no cuenta hasta que termina. Así entra en Mi semana, las horas extra, el día de descanso trabajado y el reporte para la
autoridad. La regla sigue la **vigencia del horario**: un horario sin comida (todos los anteriores a esta decisión) cuenta como
antes, solo el tiempo entre marcas, y un horario nuevo no cambia semanas confirmadas u objetadas. Con la hora de entrada, la
app dice a qué hora sale la persona: entrada + horas + (comida − lo que cuenta). *Interpretación:* en jornada continua solo la
media hora cuenta, aunque la comida sea más larga y la persona pueda salir; la ley y la jurisprudencia citada hablan de la media
hora y del caso en que no se puede salir.

*Hora de entrada y retardo* · Interpretación · la LFT no fija una tolerancia de retardo ni obliga a registrar la hora de
entrada. Humetría deja que RH escriba, si quiere, la hora de entrada de cada día del horario y que la empresa fije una
**tolerancia** (por omisión 10 minutos, de 0 a 120). El retardo es la diferencia entre esa hora y la **primera marca de
entrada** del día, cuando pasa de la tolerancia (con la tolerancia exacta no hay retardo). **Solo se muestra**: no
descuenta minutos, no genera faltas y no cambia lo trabajado ni lo programado. Una marca de entrada sin conexión cuenta para
el retardo con su hora contada (3.3.1), también mientras está por verificar. Un día de descanso, con una ausencia
aprobada, sin marca o sin hora de entrada no tiene retardo. La tolerancia la fija la empresa porque la ley no la fija, y un
centro puede tener la suya (4.1). La pantalla de la política dice desde qué minuto hay retardo («Retardo a partir del
minuto 11» con 10 de tolerancia); apagar la tolerancia es poner 0.

*Retardo de un día de visita* · Humetría · decisión del dueño, 2026-12-02 · cuando la **primera marca de entrada** del día se
hizo de visita en un centro habilitado (4.2), el retardo compara la hora local **del centro visitado** contra la hora de
entrada de su horario: quien vive en la Ciudad de México y entra a las 09:00 de Tijuana en un horario de las 09:00 llega
puntual, aunque en su centro base fueran las 11:00. Lo decide solo la marca de entrada: si entró en su centro base y salió de
visita, se mide con el reloj de su base; si el centro visitado tiene la misma zona, no cambia nada; una entrada en un centro
no habilitado («fuera de su centro», 4.2) sigue sin retardo. Una entrada sin conexión de visita se mide igual, con su hora
contada (3.3.1). Cada fecha toma la diferencia de horario de ese día, así que el cambio de horario de verano en la frontera
(Tijuana lo sigue, la Ciudad de México no) mueve la diferencia de dos horas a una. Una entrada que Recursos Humanos agrega
(5.4) no es de visita y se mide con el reloj de su base. Lo demás no cambia: el día, la semana, las horas y la hora que
muestran el reporte y Mi semana siguen en la zona del centro base (arriba), así que el día puede decir «11:00» sin retardo,
y su «De visita en <centro>» lo explica. «Sin llegar» en «Hoy», antes de que haya una marca, se sigue midiendo con el reloj
del centro base: todavía no se sabe a qué centro irá. *Justificación:* la persona cumple el horario donde está; medirla con
el reloj de un centro donde no está le cargaría un retardo que no existe.

**2.7 Sin merma salarial** · Norma · transitorio séptimo: la reducción no baja sueldos, salarios ni prestaciones. Para
el costo en vivo de horas extra, la base del cálculo no cambia por la reducción.

**2.8 Interpretación abierta: dónde empieza el «triple»** · Interpretación · el art. 68 dice «que supere lo establecido
en el artículo 66», y el art. 66 se alcanza gradualmente (9 h en 2027). Humetría toma como límite del tiempo doble **el
tope de ese año** y marca como triple lo que lo supere, hasta 4 h por semana. Si la STPS o un criterio posterior lo
leen distinto, se cambia aquí y en la tabla por año.

**2.9 Qué es tiempo extra en una semana** · Interpretación · arts. 58, 59, 61, 66, 68 y 69 · decisión del dueño, 2026-11-30
(D6) para los turnos nocturno y mixto

La ley fija los topes pero no dice cómo se cuenta el extra de cada día. Humetría lo cuenta así, en minutos y sin
redondear:

- El tiempo extra de un día es lo trabajado **por encima de lo programado ese día**. Un día corto no se compensa con el
  extra de otro.
- Lo trabajado en un **día de descanso** se cuenta aparte (para el pago del art. 73) y no es tiempo extra.
- Lo trabajado en un **día festivo** (los del art. 74 y los que la empresa agregó en Vacaciones y permisos) se cuenta como
  cualquier día de su horario, porque el salario de ese día ya lo cubre, y el reporte lo señala («Trabajó en día festivo
  (art. 75)») para que RH pague el doble del art. 75, también en la fila de un turno que empezó la víspera y entró al festivo
  (por los minutos de cada día natural, 2.5).
- En el turno **diurno**, lo programado es ordinario aunque un día pase de 8 h, porque el horario se distribuye por
  acuerdo (2.6). Pero si la suma de lo ordinario de la semana rebasa el **máximo semanal del año** (2.1), el exceso pasa
  a tiempo extra, del día en que se cruza el máximo en adelante.
- En los turnos **nocturno y mixto**, lo ordinario de un día llega como máximo a su jornada del art. 61: **7 h la nocturna
  y 7 h 30 min la mixta**. Lo trabajado por encima es tiempo extra aunque el horario lo programe. Una persona de turno
  nocturno programada 6 × 8 h en 2026 tiene 1 h extra cada día, 6 h a la semana. *Justificación:* el art. 61 fija la
  duración máxima de cada jornada por su tipo («siete [horas] la nocturna y siete horas y media la mixta»), y la
  distribución por acuerdo del art. 59 se pensó para repartir las horas de la semana (el sábado libre), no para alargar
  una jornada nocturna, cuyo límite menor protege la salud de quien trabaja de noche; ante la duda, la lectura más
  favorable a la persona trabajadora (art. 18). Decisión del dueño, 2026-11-30 (D6); la mixta sigue la misma regla porque
  el art. 61 la fija en la misma frase. El tope semanal del año (2.1) sigue aplicando a lo ordinario que quede.
- Lo trabajado en día de descanso no cuenta para el tope semanal de tiempo extra ni para el aviso de más de 4 días con
  extra.
- El extra de la semana se paga **doble hasta el tope semanal del año** (2.3) y **triple lo que lo rebase** (2.4, 2.8).
  Si el triple pasa de 4 h a la semana, se avisa: esos minutos siguen contando como triple, porque trabajados se pagan.
- Se avisa también cuando un día pasa de 12 h trabajadas (incluso en descanso), cuando un día tiene más de 4 h extra y
  cuando hay extra en más de 4 días de la semana.
- Quien **no tiene horario** vigente se cuenta con 8 h cada día (la jornada diurna del art. 61) y el **domingo de descanso**
  (art. 69: «se procurará que el día de descanso semanal sea el domingo»): un domingo trabajado es día de descanso trabajado
  (art. 73), no tiempo extra. Decisión del dueño, 2026-11-30.
- Un **día sin cubrir** (5.2) no es un día corto ni cambia el cálculo del extra: solo impide confirmar la semana. Quien no
  tiene horario vigente ese día (ninguno, o un día anterior a su primer horario, 2.6) no tiene días sin cubrir.

**2.10 Autorización de horas extra** · Humetría · decisión del dueño, 2026-12-04 · la ley no pide autorizar el tiempo
extra; la empresa puede exigirlo («Las horas extra requieren autorización», apagado por omisión), y un centro puede tener
su propia regla (4.1). Entonces cada día con tiempo extra (como lo cuenta 2.9, también el que nace de pasar el máximo
semanal ordinario) queda **Pendiente**, **Autorizado** o **No autorizado**. Se decide el día completo, sin autorización
parcial; el trabajo en día de descanso va aparte y no pide autorización, y un día abierto o sin salida no tiene extra que
decidir. No tiene fecha de inicio: encendida aplica a todos los días con extra, también los anteriores, que quedan por
autorizar; apagada conserva las decisiones y deja de mostrarlas, y al volver a encenderla vuelven.

Decide quien administra Asistencia, con un motivo; quien solo consulta ve el estado, no el motivo. Nadie decide sobre sus
propios días (5.4). Las decisiones son de **solo inserción** y manda la última; se puede cambiar una decisión. Cada
decisión guarda los minutos que se decidieron: si una corrección o un cambio de horario cambia los minutos del día, el día
vuelve a Pendiente, y si regresan a los decididos, la decisión vuelve a aplicar. Decidir no reabre una semana confirmada
(5.2): la autorización no es parte de lo marcado. Cuando un día queda No autorizado la persona recibe un aviso, uno por
persona aunque sean varios días y sin el motivo; autorizar no avisa. Cada decisión va a la bitácora con la persona, la fecha, la decisión y los minutos; el motivo no va al log.

**Todo lo trabajado se registra, se muestra y entra al reporte, esté autorizado o no**: un extra no autorizado no se
resta del registro, de Mi semana ni del reporte para la autoridad, y se paga doble o triple como dice 2.9.
*Justificación:* la ley obliga a pagar el tiempo extra trabajado (arts. 66 y 68, 2.3 y 2.4) y a registrar la jornada (1.1); ocultar o restar horas
trabajadas haría el registro indefendible. La autorización es un control interno de la empresa, no una regla de lo que se
registra, por eso el texto del acuerdo (5.1) no cambia.

## 3. Qué registra Humetría y qué no

**3.1 Inicio y fin de jornada** · Norma (1.1). **3.2 Pausa de comida y descansos** · Humetría: la ley no los pide, pero sin
ellos no se puede calcular tiempo efectivo ni horas extra de forma defendible. Se registran como marcas de pausa. Las pausas también pueden marcarse sin conexión, con la regla de 3.3.1.

**3.3 Hora del servidor** · Humetría: la hora de una marca en línea la pone el servidor; la de una marca sin conexión la
declara la persona y el servidor la acota (3.3.1). El reloj del teléfono nunca es prueba.

**3.3.1 Marca sin conexión** · Humetría · una marca hecha sin conexión es válida, cuenta en horas y horas extra, y lleva la
etiqueta «Sin conexión · por verificar» hasta que Recursos Humanos la revisa. La persona declara la hora y el servidor la
acota: no puede ser **anterior** al último contacto del teléfono con el servidor (el boleto), al inicio de la ventana del QR
del centro si lo leyó (el QR prueba que el código existía: la marca es «no antes de» esa ventana, no «a esa hora»), ni a la
marca anterior; y no puede ser **posterior** a la recepción ni a la marca siguiente. Cuenta la hora declarada llevada a ese
intervalo, pase el tiempo que pase entre el boleto y la recepción (dentro del horizonte del boleto), y se señala para revisión
si ese intervalo pasa de 240 minutos. El orden del día se juzga a la hora contada. La hora declarada es **no probada**. Un QR leído más de 30
minutos antes de la hora declarada no sube la evidencia (la marca queda como sin QR). Si el intervalo queda vacío, la marca no
se acepta. Una marca que llega **sin posición** donde se pide (todas, salvo teletrabajo) no se acepta (3.4). Se señalan para revisión primero las marcas con intervalo de más de 240 minutos, con un QR viejo,
fuera de la zona del centro, en un centro sin zonas configuradas (`zones_not_configured`: hay posición, pero nada contra qué compararla) o cuya hora contada difiere de la declarada. La posición y la zona se leen como en línea: en teletrabajo (por el horario del día declarado) no se guarda posición ni se señala nada de ella (4.3); en un centro en campo, y para el personal de confianza sin QR donde la política le deja usar el navegador, se guarda la posición sin zona y no se señala (4.4 y 4.5). El boleto vale hasta 35 días (el horizonte de la
corrección); más viejo, no se acepta. Una marca declarada después de que se revocó la llave que la firmó no se acepta. Toda
marca no aceptada queda en el teléfono como «No aceptada» con su motivo; si traía boleto y firma válidos, también queda
registrada para Recursos Humanos. Nada aceptable se pierde en silencio (salvo que se borren los datos del teléfono antes de
entregarla). *Pendiente de revisión del usuario: los umbrales de 240 minutos, 30 minutos y 35 días.*

*Reglas del centro sin conexión* · Humetría · decisión del dueño, 2026-12-02 · sin conexión no cambia nada con las reglas
por centro (4.1): la marca se señala según las reglas de **su** centro, no se bloquea.

*Tableta del centro* · Humetría · decisión del dueño, 2026-12-02 · la tableta del centro (4.2, «Tableta del centro con
gafete y PIN») marca **solo con conexión**: la hora la pone el servidor (3.3). Sin señal, avisa y la marca se pide después
como corrección. *Justificación:* guardar marcas en la tableta guardaría el PIN o la firma de varias personas en un aparato
compartido.

**3.4 Ubicación** · Humetría · se guardan **las coordenadas, su precisión y la zona de la geocerca** donde se marcó, para
poder demostrar dónde se hizo dentro de un centro grande. En un centro que marca **en campo** (4.5) se guardan las
coordenadas y su precisión aunque la marca caiga fuera de toda zona. Es un dato personal; por eso se informa en la aceptación
(criterio 5.1), solo se captura **al marcar** (nunca en segundo plano ni entre marcas; sin conexión se toma en el teléfono al marcar, viaja con
la marca y se guarda igual, salvo en teletrabajo, donde no se guarda: 3.3.1), solo lo ven los roles
autorizados, y se conserva por el plazo de la empresa (criterio 7.1): al cumplirlo se borra (7.2). Base: LFPDPPP (copia en
`../nom-037/fuentes/lfpdppp-extracto.txt`: arts. 3-VI, 7, 8 y 9).

*Ninguna marca sin ubicación* · Humetría · decisión del dueño, 2026-12-10 · una marca hecha desde el teléfono o el portal
**sin coordenadas no se toma**, en un centro presencial (con zonas o sin ellas, con QR o sin él, bloquee o permita fuera de
zona la política) y en campo, con conexión (`no_location`) o sin ella (`no_position`, 3.3.1). La política decide **dónde**
se puede marcar, nunca si se marca sin ubicación: en campo se marca en cualquier lugar, pero con ubicación. Una lectura menos
precisa que el máximo sí trae coordenadas y sigue las reglas de 4.2 y 4.5. El personal de confianza desde el navegador (4.4)
no se bloquea por zona, pero su ubicación se pide y se guarda con la zona en que cayó. Se exceptúan solo el teletrabajo
(4.3), por privacidad: ahí la ubicación no se toma. En la tableta del centro (4.2) se guarda la de la tableta. La app no
ofrece marcar sin ubicación: con el permiso negado lleva a activarlo y, sin lectura a tiempo, pide intentar otra vez.
*Justificación:* una marca sin ubicación no prueba dónde se hizo, y el dueño decidió que no debe existir; la persona que no
puede marcar pide una corrección (5.4).

*Marca en la tableta del centro* · Humetría · decisión del dueño, 2026-12-02, cambiada el 2026-12-10 · en una marca hecha en
la tableta del centro (4.2) se guarda en qué pantalla se hizo y **la ubicación de la tableta** en ese momento (sus
coordenadas y su precisión, sin zona); sin ella la marca no se toma (`no_location`). Nunca es la ubicación del teléfono de la
persona. Se borra al cumplir el plazo como cualquier otra (7.2). *Justificación:* el dueño decidió que ninguna marca exista sin
coordenadas (2026-12-10); la de la tableta prueba dónde estaba la pantalla al marcar y no es un dato de la persona.

## 4. A quién le toca registrar, y cómo

**4.1 Todas las personas empleadas, por defecto** · Interpretación (1.2). Una **política por empresa** define por grupo
(`StaffGroup`) y por modalidad (presencial / teletrabajo) qué métodos de marcaje son válidos.

*Reglas por centro* · Humetría · decisión del dueño, 2026-12-02 · la política de la empresa es la base de todos los
centros. Un centro puede cambiar **cómo marca** (4.5) y, solo si la empresa lo permite («Los centros pueden cambiarla»,
apagado por omisión y que solo el dueño enciende), seis reglas: qué pasa fuera de zona (4.2), el QR en la entrada y la
salida, el QR en la comida (4.2.1), la tolerancia de retardo (2.6, de 0 a 120 minutos), la autorización de horas extra
(2.10: se exige o no se exige) y el tope interno de horas extra (2.3: de 1 h al tope legal del año, o sin tope). Cada regla
se hereda o es propia del centro. Aflojar una regla (4.2; también subir la tolerancia, dejar de exigir la autorización o
subir o quitar el tope interno) pide un motivo. Si la empresa apaga el permiso, todos los centros vuelven a su política; lo
que tenían propio se conserva sin aplicar. La conservación, la precisión de la ubicación y el personal de confianza siguen
siendo de la empresa. Quien cambia las reglas de un centro es quien administra Asistencia, cuando el dueño lo permite.

La tolerancia, la autorización y el tope interno de una persona son los de su **centro base** (4.2), leídos con su valor de
hoy, también en semanas pasadas y en un día de visita (la hora del retardo se sigue midiendo con el reloj del centro
visitado, 2.6): marcar de visita en otro centro no cambia su regla, así que nadie tiene dos en una semana. *Decisión del
dueño, 2026-12-04*, que cambia la del 2026-12-02 que dejaba la tolerancia pareja para todos.

*Justificación:* un centro grande y uno sin señal no se marcan igual, y una obra y una oficina no llevan igual el tiempo
extra; dejar que cada centro ajuste esas reglas, con el permiso del dueño, evita una política que no le queda a ninguno,
sin soltar lo que da valor al registro (la conservación) ni lo que debe ser parejo para todos (el personal de confianza).
Que mande el centro base sigue a la semana y al reporte de la persona (2.6 y 6.1), que ya viven ahí.

**4.2 Presencial** · el método fuerte es **QR rotativo del centro + geocerca** a la vez; solo uno de los dos es evidencia
más débil (criterio 5.3). **Por defecto se bloquea marcar fuera de toda zona**; la empresa puede cambiar su política a
«permitir y señalar» (la marca queda como evidencia media y señalada). Aun bloqueando, la persona puede pedir una corrección. Sin conexión **no se bloquea** fuera de zona: la marca se señala
(3.3.1; en un centro sin zonas, como «sin zonas configuradas»), porque la persona no puede saber si la zona la aceptaría.

*Regla propia del centro* · Humetría · decisión del dueño, 2026-12-02 · un centro con regla propia (4.1) usa la suya en
lugar de la de la empresa. **Aflojar** una regla (de bloquear a permitir y señalar, o dejar de exigir un QR) pide un motivo
escrito y queda en la bitácora con su antes y su después; endurecerla solo queda en la bitácora. Sin conexión no cambia nada
(3.3.1): la marca se señala según las reglas de su centro, no se bloquea. *Justificación:* aflojar baja la evidencia de las
marcas de ese centro (5.3); el motivo escrito y la bitácora dicen quién lo decidió y por qué.

*Personas que marcan en varios centros* · Humetría · decisión del dueño, 2026-12-02 · cada persona tiene su **centro
base** (el de su expediente) y Recursos Humanos puede habilitarle hasta **3 centros más**. En un centro habilitado valen el
QR, la zona y las reglas de ese centro. Una marca fuera del centro base se señala «De visita», como información y no como
aviso. No hay calendario de qué día le toca cada centro. Su horario y su reporte siguen al centro base (2.6 y 6.1). En un
centro habilitado la persona marca con su QR o, donde ese centro no lo pide, dentro de una de sus zonas. Un centro que no le
habilitaron sigue como siempre: su QR se toma solo donde la regla de fuera de zona del centro base es «permitir y señalar», y
la marca queda «fuera de su centro», leída a la hora de ese centro. Si la persona pasa a tener como base uno de sus centros
habilitados, ese deja de estar en la lista; un centro archivado deja de valer. Quien administra Asistencia los habilita;
quien solo consulta los ve; nadie cambia los suyos (5.4).

*Tableta del centro con gafete y PIN* · Humetría · decisión del dueño, 2026-12-02 · quien no usa teléfono marca en una
**pantalla del centro a la que Recursos Humanos le permitió marcar**, con su **gafete** (un código al azar que se lee con
la cámara o se escribe) y un **PIN de 6 números** (5.5). No pide QR ni geocerca: el lugar lo prueba la pantalla emparejada
con el centro, que se puede revocar al instante. Marca solo con conexión (3.3.1) y con la ubicación de la tableta (3.4); su evidencia es
Media (5.3).

**4.2.1 QR por tipo de marca** · Humetría · la política dice en qué marcas el QR es obligatorio estando en el centro: en la
**entrada y la salida** (`require_qr_onsite`, por omisión sí) y en la **salida a comer y el regreso** (`require_qr_breaks`,
por omisión no). Donde el QR es opcional la marca se toma por geocerca; si la persona escanea uno, vale como siempre (uno que
no verifica se rechaza). En un centro **sin zonas** el QR sigue siendo obligatorio en toda marca, porque nada más prueba dónde
está la persona. En campo, en teletrabajo y para personal de confianza no cambia nada (4.3, 4.4 y 4.5). Sin conexión no cambia
(3.3.1): la marca se señala, no se bloquea.

*QR propio del centro* · Humetría · decisión del dueño, 2026-12-02 · con el permiso de la empresa (4.1), un centro puede
tener su propia regla del QR en la entrada y la salida y en la comida; dejar de exigirlo es aflojar (4.2: motivo escrito y
bitácora). Un centro **sin zonas** no puede dejar de exigir el QR: nada más prueba dónde está la persona.

**4.3 Teletrabajo (NOM-037)** · sin geocerca; marca desde su dispositivo con la confirmación del dispositivo vinculado.

**4.4 Personal de confianza** · son empleados (`Employee`) como todos; **no necesitan cuenta de usuario**. Registran desde
el navegador de la computadora con el mismo dispositivo vinculado o con una llave de acceso en esa computadora, siempre con
su ubicación (3.4), que se guarda sin que una zona los bloquee. Si luego
la STPS los exceptúa, basta cambiar la política.

*Tableta del centro* · Humetría · decisión del dueño, 2026-12-02 · el personal de confianza también puede marcar en la
tableta del centro con gafete y PIN (4.2).

**4.5 Centro en campo** · Humetría · cada centro marca **igual que la empresa** (por omisión) o **en campo** (una obra,
rutas, visitas). En campo no se pide zona ni QR: la persona marca desde su celular donde esté y se guarda su ubicación
(3.4) sin zona que la limite. El QR sigue disponible y es opcional (uno que no verifica se rechaza). Un centro en campo
no necesita zonas ni pantalla para que su gente marque, y una persona nueva en él hereda el modo sin tocar su horario; la
modalidad remota por persona (4.3) queda para quien teletrabaja en un centro presencial y manda sobre el modo del
centro. La hora sigue siendo la del servidor (3.3). Cambiar el modo de un centro va a la bitácora.

*Reglas por centro en campo* · Humetría · decisión del dueño, 2026-12-02 · en un centro en campo las reglas de zona y de
QR (4.1, 4.2 y 4.2.1), de la empresa o propias, no aplican. La tolerancia de retardo, la autorización de horas extra y el
tope interno (4.1) **sí aplican** en campo, de la empresa o propias (decisión del dueño, 2026-12-04).

## 5. Acuerdo y evidencia

**5.1 Aceptación antes de la primera marca** · Humetría · antes de su primera marca, la persona acepta el acuerdo de
registro electrónico: medios, datos que se registran (incluida la ubicación), cómo se corrige, quién ve, plazo de
conservación y su valor de prueba. Lo **firma aparte, antes de marcar** (decisión del dueño, 2026-12-05; spec «Firma por
documento» §7): lee el acuerdo completo, traza su firma (o dice «No puedo trazar») y la confirma con su propia llave; la marca
ya no lleva la aceptación. Se firma una vez por versión y nunca como una «confirmación sin firma». Cada firma deja su
**acta** (folio, texto congelado, trazo, nivel de firma), que la persona y quien lee el registro pueden ver e imprimir; sin la
aceptación de la **versión vigente** no puede marcar y la marca rechazada le muestra el texto a firmar. Si el texto cambia
(por ejemplo, el plazo de conservación), la siguiente marca pide firmar la versión nueva. Se guarda el texto, su versión, el
acta con que firmó y el momento; las aceptaciones de antes de las actas (con la llave o el gafete guardados en la
aceptación) siguen valiendo para su versión. Sin conexión: la marca puede guardarse en el teléfono
hasta entregarse; la hora la declara la persona y el servidor la acota (3.3.1); la posición se captura en el teléfono; y existe
un plan B con una llave propia del teléfono para quien su llave de acceso no firma sin conexión. Una versión del acuerdo
publicada mientras la persona estaba sin conexión no rechaza una marca anterior.

*Aceptación en la tableta del centro* · Humetría · decisión del dueño, 2026-12-02 · quien marca en la tableta del centro
(4.2) acepta el acuerdo ahí, firmado con su gafete y su PIN (5.5) en lugar de la llave del teléfono; se guardaba el gafete
con que se firmó. Desde las actas se firma en «Documentos por firmar» de la misma pantalla, con gafete, PIN y trazo, y el
acta dice «Firmado en la tableta»: el reporte a la autoridad la sigue contando como aceptada con gafete (6.1). El texto del acuerdo dice entonces, en una **versión nueva** (quien aceptó la anterior vuelve a aceptar
en su siguiente marca):

- en *Cómo se registra*, se agrega: «Si no usa teléfono, puede registrar en la tableta de su centro de trabajo con su gafete
  y un PIN de seis números que usted elige. No preste su gafete ni diga su PIN.»;
- en *Cómo se registra*, «con este dispositivo y su huella, su rostro o el PIN de su teléfono» pasa a «con su dispositivo y
  su huella, su rostro o el PIN de su teléfono», porque en la tableta no es «este dispositivo» suyo;
- en *Qué se guarda*, se agrega: «En la tableta no se toma su ubicación; se guarda en qué pantalla marcó.»;
- en *Cómo se corrige*, se agrega: «Quien registra en la tableta confirma u objeta ahí su semana.»

*Justificación:* sin esa vía, quien no tiene teléfono no podría aceptar el registro y su registro no sería «acordado»
(1.3). Una aceptación con gafete y PIN prueba el acuerdo **con menos fuerza** que una llave de acceso: un gafete y un PIN se
pueden prestar. Por eso su evidencia es Media (5.3) y conviene que la revisión legal (9.4) lea esta vía antes del primer
cliente que la use.

*Llave del teléfono (app)* · Humetría · decisión del dueño, 2026-12-04 · en la app de la persona, su llave es una **llave del
teléfono**: ECDSA P-256 que la app crea en el hardware seguro (Secure Enclave o Android Keystore), no se puede extraer y solo
firma tras su huella, su rostro o el código del teléfono. **Sustituye a la llave de acceso (passkey)** en todo lo que este
criterio y el 5.2 firman «con su propia llave», y cuenta como **identidad fuerte** (5.3). Se registra **solo con una
invitación que Recursos Humanos emite** (un solo uso, 48 h), nunca con un enlace que la persona pide; la persona tiene **un
teléfono activo**: registrar otro revoca el anterior. Cada registro queda en la bitácora; quien tiene correo recibe un aviso
con «No fui yo» y Recursos Humanos ve el teléfono registrado. Sin conexión firma esa misma llave: la app no tiene plan B. El
plan B del portal web (arriba) sigue igual hasta que el portal se retire. Las filas firmadas con una passkey conservan su
referencia, y esas llaves se conservan con el registro (7.1). *Justificación:* firma sin depender del proveedor de
contraseñas (en la prueba del 2026-11-20 la passkey no firmó de forma confiable sin conexión), no se sincroniza a otro
aparato y deja un solo camino de firma; la invitación es la que dice de quién es el teléfono. *Límite:* en esta primera
versión no hay atestación de la tienda (App Attest, Play Integrity): el servidor **no puede comprobar** que la llave vive en
el hardware del teléfono y confía en la app.

*Texto del acuerdo para la llave del teléfono* · Humetría · decisión del dueño, 2026-12-04 · se publica como **versión
nueva** del acuerdo cuando la app permita marcar (quien aceptó la anterior vuelve a aceptar en su siguiente marca); hasta
entonces el texto no cambia. En *Cómo se registra*:

- la frase que dice que se registra con el dispositivo y la huella, el rostro o el PIN del teléfono queda: «Usted registra el
  inicio y el fin de su jornada, y el inicio y el fin de sus pausas, con la aplicación de Humetría en su teléfono y su huella,
  su rostro o el código de ese teléfono.»;
- se agrega a continuación: «Su teléfono se registra con la invitación de Recursos Humanos y guarda una llave propia con la
  que usted firma. Solo puede tener un teléfono registrado a la vez. No preste su teléfono ni diga su código.»

Con «Regresé a trabajar» (5.2, v0.18), en *Qué se guarda* se agrega: «Si después de marcar su salida regresa a trabajar el
mismo día, se guarda el motivo que usted escriba; lo ve Recursos Humanos.» Es una **versión nueva**: quien aceptó la anterior
vuelve a aceptar en su siguiente marca.

**5.2 Conformidad semanal** · Humetría · cada semana la persona revisa su registro y lo **confirma** u **objeta** con
motivo. Cada respuesta con su llave deja su **acta** (spec «Firma por documento» §8; decisión del dueño, 2026-12-05): sin
trazo, congela la semana tal como la leyó, su versión y lo que contestó, con el motivo de una objeción; las actas anteriores
de la misma semana se conservan. Solo quien administra el registro abre el acta de otra persona, porque lleva el motivo
(criterio v0.12, M4). En la tableta del centro se contesta como antes, con gafete y PIN, sin acta. Lo confirmado es contenido «acordado» (1.3). Lo objetado queda a la vista de RH hasta resolverse: RH ve el
motivo, recibe un aviso y la resuelve con una nota que la persona lee; la semana vuelve a pendiente para que la persona la
confirme o la objete otra vez. Lo acordado incluye las ausencias aprobadas de la semana: aprobar o cancelar una ausencia,
o corregir una marca, reabre la semana confirmada u objetada; una marca sin conexión que llega después de confirmar una
semana la reabre, y la persona la confirma de nuevo.

*Días sin cubrir* · Humetría · no se confirma una semana con **días sin cubrir**: un día laborable de su horario vigente
ese día, ya terminado, sin marcas (o con una entrada sin salida), que no sea de descanso, festivo ni anterior a su fecha
de alta, ni tenga una ausencia aprobada en Vacaciones y permisos. Una entrada sin salida del día de ayer aún no cuenta como día
sin cubrir: puede ser un turno de noche en curso, y «Día abierto» detiene la semana hasta que se marque la salida. Se suma a los bloqueos que ya existen (`no_marks`, y «Día
abierto», `day_open`: la última jornada sin marca de fin): «Día abierto» habla de una jornada empezada; «día sin cubrir», de un
día sin ninguna marca. Aplica a las empresas con el módulo de Vacaciones y permisos (sin él nadie puede justificar el día, y no aplica); la plataforma puede apagar el bloqueo (`attendance.week.block_uncovered_days`)
y entonces solo lo registra. La persona puede objetar la semana, pedir una corrección (agregar la marca que falta) o pedir a
Recursos Humanos que registre la ausencia como permiso. *Decisión del dueño, 2026-11-24: solo con Vacaciones y permisos.*

*Conformidad en la tableta del centro* · Humetría · decisión del dueño, 2026-12-02 · quien marca en la tableta del centro
confirma u objeta su semana ahí, firmado con su gafete y su PIN (5.5) en lugar de la llave del teléfono; se guarda el
gafete con que se firmó. Valen los mismos bloqueos para confirmar: días sin cubrir y «Día abierto».

*Salida olvidada* · Humetría · decisión del dueño, 2026-11-30 (D1) · una jornada abierta **16 horas o más**
(`attendance.punch.forgotten_end_hours`) perdió su salida: la persona ya puede marcar una **entrada nueva**, y Marcar solo le
ofrece esa. La jornada anterior queda «Sin marca de fin», con las horas de sus tramos cerrados y nada del tramo abierto (sin
horas extra), para que Recursos Humanos la corrija o la persona pida la corrección; su salida o una pausa ya no se aceptan, para
que nadie registre una jornada de 24 horas por cerrar la anterior. Las 16 horas dejan pasar la jornada más larga legal (12 h,
art. 68) con sus pausas. Lo mismo vale para una marca sin conexión. Una corrección sí puede cerrar una jornada real de 16 horas
o más (lo que rebasa un límite se registra, no se bloquea, 2.3). La semana con un día así no se confirma («Día abierto»,
`day_open`), con o sin Vacaciones y permisos, hasta que se corrija.

*Regresé a trabajar* · Humetría · decisión del dueño, 2026-12-04/07 · una entrada nueva, tras una jornada **cerrada** con
su salida, es un **regreso** si pasa una:

1. cae en el mismo día de jornada que la cerrada; o
2. pasaron **menos de 8 h** desde la salida y no está a ±4 h de la hora de entrada de la jornada de otro día.

El «día de jornada» de un instante es la fecha cuya hora de entrada del horario queda a ±4 h; si ninguna, su fecha local.
Una jornada con la salida olvidada (16 h, «Salida olvidada») no está cerrada.

| Horario | Entró | Salió | Vuelve | ¿Regreso? |
|---|---|---|---|---|
| 9:00 | lun 9:00 | lun 18:00 | lun 20:00 | Sí |
| 9:00 | lun 9:00 | lun 18:00 | mar 9:00 | No |
| 22:00 | lun 22:00 | mar 06:00 | mar 07:00 | Sí |
| 22:00 | lun 22:00 | mar 06:00 | mar 22:00 | No |
| sin hora | lun 23:00 | mar 08:00 | mar 22:00 | No |
| sin hora | mar 00:30 | mar 08:00 | mar 22:00 | Sí (límite conocido: RH captura la hora de entrada) |

- En el teléfono con conexión el motivo es obligatorio, de 1 a 500 caracteres; sin él, la marca se rechaza con
  `return_reason_required` y se abre el formulario. En una entrada que no es regreso el motivo se descarta.
- Sin conexión y en la tableta **nunca se rechaza**: sin conexión el motivo viaja en la nota de la marca.
- La señal «Regresó a trabajar» la **calcula el servidor** sobre las marcas vigentes; solo el motivo se guarda.
- El motivo lo lee quien administra Asistencia; quien solo consulta ve la señal. El reporte a la autoridad (6.1) y el CSV
  llevan solo la señal; Humi, solo el conteo. El motivo nunca va a logs ni a la bitácora.
- El acuerdo (5.1) lo dice en *Qué se guarda*; por ser texto nuevo, es una versión nueva y todos vuelven a aceptar.

*Justificación:* quien vuelve a trabajar tras marcar su salida abre otra jornada; sin un motivo, RH no distingue un regreso
legítimo de una marca equivocada, y la persona no tiene cómo explicarlo en su propio registro.

**5.3 Nivel de evidencia por marca** · Humetría · cada marca guarda cómo se hizo (QR más geocerca, solo geocerca, solo QR,
navegador de confianza, remoto, en campo, corrección) y el reporte lo muestra. «Fuerte» es la marca **completa para su
modo**: QR más geocerca en un centro presencial; en un centro en campo, una ubicación con precisión dentro del máximo de
la política (método `field`). En campo sin ubicación utilizable (ninguna, o menos precisa que el máximo, que igual se
guarda) es «Media» (método `field_unlocated`), o «solo QR» si escaneó un QR válido; sin ninguna ubicación no se toma
(3.4, decisión del dueño, 2026-12-10). El reporte señala esos días con
«Marcó en campo», como información y no como aviso. Las marcas sin conexión usan el método `offline_qr` («Media») o
`offline_declared` («Básica»): la evidencia es el mínimo entre la base de tiempo y la identidad (llave de acceso o llave del
teléfono de la app: fuerte; plan B del portal web: media), y la revisión de Recursos Humanos no la sube. *Pendiente de
revisión del usuario: el plan B con evidencia media.*

*Llave del teléfono (app)* · Humetría · decisión del dueño, 2026-12-04 · la llave del teléfono registrada con invitación de
Recursos Humanos (5.1) cuenta como **identidad fuerte**, igual que una llave de acceso. No sube nada por sí sola: una marca
en línea es «Fuerte» solo si está completa para su modo, y una sin conexión no pasa de lo que da su base de tiempo («Media» o
«Básica»). El plan B del portal web (una llave que crea el navegador tras una prueba reciente) **no** es esta llave y sigue
siendo identidad media. *Justificación:* la ligan a la persona una invitación de un solo uso que solo emite Recursos
Humanos y el desbloqueo del teléfono en cada firma; sin atestación de la tienda, que la llave viva en el hardware no se puede
comprobar (5.1).

*Tableta del centro* · Humetría · decisión del dueño, 2026-12-02 · la marca en la tableta del centro (4.2) tiene el método
«Tableta del centro (gafete y PIN)», con evidencia **Media**, nunca Fuerte: un gafete y un PIN se pueden prestar. La
revisión de Recursos Humanos no la sube.

**5.4 Registro inalterable** · Humetría · las marcas son de **solo inserción** (trigger de Postgres, como `audit_entries`).
Una corrección es una **marca nueva** con autor, motivo y referencia a la original; la original nunca se edita ni se
borra. Una marca que falta, agregada por Recursos Humanos o al aprobar la solicitud de la persona, va al centro y la zona
de su día (donde empezó la jornada que cierra; si no cierra ninguna, el de las marcas vecinas o el que la persona tenía ese
día), nunca al centro al que se cambió después. La que cierra una jornada que empezó de visita (4.2) queda de visita en ese
mismo centro, en la zona de su centro base (2.6); una corrección conserva la visita de la marca que corrige. Esto responde a lo que se exige para sostener el valor probatorio: identificar quién registró y cuándo, detectar
alteraciones, y explicar quién puede modificar y qué controles lo impiden.

*La corrección del día* · Humetría · decisión del dueño, 2026-12-04 · la persona pide en una sola solicitud, con una sola
firma, todo lo que cambia de un día (mover marcas y agregar las que faltan), y se valida **como quedaría el día**, contando
lo que ya está pendiente: no se envía una corrección cuyas horas no cuadran, y se dice por qué. Recursos Humanos la resuelve
junta y recibe la persona un solo aviso; puede aprobar parte, marca por marca, si lo aprobado deja el día en orden, y
rechazar siempre se puede, con su nota. La persona no retira ni cambia lo pendiente: pide que se lo rechacen. Cada marca
corregida o agregada sigue siendo **una marca nueva** con su autor, su motivo y su referencia; nada de lo anterior se edita.

*Revisión de una marca sin conexión* · Humetría · la revisión es un registro nuevo enlazado a la marca, de solo inserción; la
vigente es la última. «Correcta» solo agrega esa revisión y no cambia la hora. «Incorrecta» siempre va con su corrección
(anular la marca o una marca nueva a la hora que escribe Recursos Humanos), en una sola operación. Como en toda corrección,
no se anula una marca si el día quedaría abierto o en desorden y ya hay marcas después: se corrige su hora.
Mientras no se revisa, la marca cuenta. Recursos Humanos se entera de las que tienen banderas o llevan más de 7 días sin
verificar (`attendance.offline.review_age_days`) en «Necesita tu atención» del panel y por Humi, que solo da el conteo;
no hay correo.

*Lo que respondió cada persona* · Humetría · decisión del dueño, 2026-12-16 (plan de las Disposiciones, 9.3) · la fila de
una semana en la conformidad (5.2) es solo su estado de hoy y se vacía cuando la semana vuelve a pendiente. Para que el
historial de lo que la persona respondió sea inalterable (Séptima III y Novena de las Disposiciones), cada confirmación,
objeción, resolución de Recursos Humanos y reapertura se escribe además en un registro de **solo inserción**
(`attendance_week_answers`, con trigger de Postgres como las marcas): quién firmó (llave, gafete con PIN o acta), la versión de
la semana que leyó (la huella), su motivo y la nota de Recursos Humanos, en el orden en que ocurrieron. Antes, la respuesta
dada en la tableta con gafete y PIN, que no deja acta, se perdía al reabrirse la semana: solo quedaba la bitácora con ids. El
motivo y la nota **nunca** van a logs ni a la bitácora (5.2); solo viven en este registro, que lee quien puede leer la semana.

*Nadie decide sobre su propio registro* · Humetría · decisión del dueño, 2026-12-01 · quien tiene cuenta en el panel y es
también una persona de la empresa (su cuenta y su expediente comparten el correo) no resuelve su propia solicitud de
corrección, no corrige, agrega ni anula sus propias marcas, no revisa sus propias marcas sin conexión, no resuelve su propia
objeción de la semana, no decide sobre sus propias horas extra (2.10) ni cambia su propio horario ni sus centros habilitados (4.2): lo hace otra persona de Recursos Humanos o el dueño. Quien decide sobre un
registro no puede ser la persona registrada: si no, el control que da valor probatorio a la corrección (quién la hizo y por
qué) no controla nada. Al intentarlo, el panel le dice por qué y no se escribe nada; al verificar varias marcas sin conexión
o decidir varios días de horas extra a la vez, los propios se dejan y se cuentan aparte. *Excepción:* el dueño, cuando nadie más en la empresa puede administrar
la asistencia, sí decide sobre lo suyo (si no, la empresa se quedaría sin salida), y la bitácora lo marca como autoaprobado
(`attendance.self_approved`, solo con la acción y la persona). Un horario que guarda el sistema (la empresa demo) no es de nadie.
*Gafete y PIN* (decisión del dueño, 2026-12-02): nadie se emite ni se repone su propio gafete, ni borra su propio PIN (5.5):
lo hace otra persona de Recursos Humanos o el dueño, con la misma excepción y la misma marca en la bitácora.

**5.5 Gafete y PIN** · Humetría · decisión del dueño, 2026-12-02 · Recursos Humanos emite el gafete de quien marca en la
tableta del centro (4.2) y lo entrega en mano. La persona **elige su PIN en la tableta** la primera vez; Recursos Humanos
nunca lo ve: solo puede borrarlo (la persona elige otro) o revocar el gafete. Cinco PIN equivocados bloquean el gafete **15
minutos**. Un gafete desconocido, un PIN equivocado, un bloqueo o una persona dada de baja reciben la misma respuesta. La
pantalla no muestra nombres antes del PIN y no recuerda a nadie. *Justificación:* dos factores (lo que se tiene y lo que se
sabe), el bloqueo y la revocación inmediata acotan el préstamo y el robo; la misma respuesta ante todo error no le dice a
quien prueba qué gafetes existen. Como la persona elige su PIN la primera vez, quien reciba un gafete antes que su dueño
podría elegirlo: por eso se entrega en mano.

## 6. Reporte para la autoridad

**6.1** · Norma (1.1) · Un reporte por centro de trabajo y periodo con: persona, fecha, hora de inicio y de fin, pausas,
horas ordinarias y extra, nivel de evidencia, correcciones con su motivo y estado de la conformidad. Cada descarga se
registra en la bitácora (acción sensible), y también ver el reporte en pantalla, con cualquier página, búsqueda o filtro: una
vez por persona, centro y periodo cada 30 minutos (pasar sus páginas o filtrarlo en ese rato no es otra vista). La bitácora
guarda el centro, el periodo y los días que cuenta, nunca lo que se buscó. El reporte muestra la etiqueta «Sin conexión» con la llave que firmó (también en
una marca corregida, por su marca original), si la marca sigue por verificar o Recursos Humanos ya la verificó, y cuántos días
siguen por verificar (cuentan en las horas mientras tanto). **Nombra a quien revisó cada marca sin conexión y cuándo**
(decisión del dueño, 2026-11-24): la persona de RH, la decisión (verificada o incorrecta, esta última siempre con su
corrección) y la fecha y hora local de esa revisión, la última vigente, por marca, en la pantalla y en el CSV (columnas
«Revisión sin conexión», «Revisó» y «Revisada el»); si esa persona ya no es miembro de la empresa dice «Persona de RH (ya
no tiene acceso)». Nunca la nota de la persona ni la de RH. A quien corrige no se le nombra (dice «por RH»), y la bitácora
de la empresa no cambia. Una entrega no aceptada no es una marca y no entra al reporte;
Recursos Humanos la ve en Correcciones, con su motivo.
**La autorización de horas extra** (2.10, decisión del dueño, 2026-12-04): cuando el centro base de la persona la exige,
cada día con extra dice «Extra autorizado», «Extra no autorizado» o «Extra por autorizar», en pantalla, impreso y en una
columna al final del CSV, nunca con el motivo. Es información, no un aviso: no cuenta a la persona entre las que tienen
avisos ni entra en sus filtros ni totales. Con la autorización sin exigir, la columna va vacía. Las horas ordinarias,
dobles y triples no cambian. El tope interno (2.3) no va al reporte.
**Un día de vacaciones o permiso sin marcas es una fila del reporte** (decisión del dueño, 2026-12-01): una por cada día
de la ausencia dentro del periodo, que dice «Vacaciones» o «Permiso» (nunca el tipo de permiso, C-22), sin horas, sin
evidencia ni avisos, en pantalla y en el CSV; así el reporte explica por qué la persona no marcó. Solo cuentan las ausencias
aprobadas o ya disfrutadas (no las solicitadas, rechazadas ni canceladas), y solo en empresas con Vacaciones y permisos. Un
día sin marcas no tiene centro propio: va al centro al que la persona pertenece hoy (o al que pertenecía al darse de baja),
así que de quien cambió de centro sus días de ausencia anteriores al cambio salen en el centro nuevo. Va **cada día
natural** de la ausencia, también los de descanso y festivos que caigan dentro: el reporte dice lo que el módulo de
Vacaciones registró, no recalcula días hábiles. Lleva la conformidad de su semana si la semana tiene respuesta; si no la
tiene, no dice nada: el día ausente no espera una respuesta propia (y una semana sin marcas ni siquiera se abre). En las cifras de la pantalla, los días de vacaciones y
de permiso se cuentan aparte (trabajados o no); un día sin marcas no cuenta entre los días del periodo ni entre los que
esperan conformidad. Un día con marcas estando ausente sigue diciendo «Marcó durante una ausencia»; no se bloquea ni se
avisa al marcar (decisión del dueño, 2026-12-01).

**Quién es el patrón y quién la persona** (Disposiciones de la STPS, Cuarta II y III; decisión del dueño, 2026-12-16): el
reporte lleva la razón social y el RFC de la empresa, el registro patronal del IMSS del centro (el suyo o, si no tiene, el
de la empresa: «Datos legales» y el diálogo del centro) y, de cada persona, su nombre, CURP y puesto. La Cuarta II pide RFC
**o** registro patronal: con el RFC basta, y sin registro el reporte se descarga igual y dice «Sin registro patronal». Una
persona sin CURP dice «Sin registrar»; la puesta en marcha (paso 5, con un aviso arriba) y Humi la cuentan como pendiente,
con la fecha que el Transitorio segundo fija por el tamaño de la empresa (9.2); Humi solo da el conteo, nunca quién.
La CURP se captura en la ficha de la persona (Empleados, con el filtro «Sin CURP»), en la columna `curp` del CSV de
importación, o la escribe la persona en «Mi ingreso». Del PDF del documento «CURP» de su expediente (con texto, como lo da
RENAPO; nunca de una foto ni con IA) se lee la CURP: RH la ve junto a la registrada y la guarda con un clic, y «Mi ingreso»
la deja escrita para que la persona la revise; nada se guarda solo (2026-12-17).
**Los archivos** (Séptima V, decisión del dueño, 2026-12-16): CSV, JSON (mismas filas, para cargarlo en otro sistema) y PDF.
El PDF lo prepara el servidor en segundo plano (un centro de cientos de personas no cabe en una petición), solo para un
periodo que cabe en pantalla (hasta 93 días; uno más largo se descarga en CSV o JSON), para quien lo pidió y durante 24
horas; después se borra y se genera otro. Lleva folio, «Página n de m» y la **huella de sus datos**: el SHA-256 del mismo
reporte descargado en JSON, para cotejar uno con otro. Cada descarga del PDF va a la bitácora con su folio. «Imprimir»
sigue abriendo la hoja para imprimir desde el navegador.
*Mi registro* (Séptima V y Sexta, 2026-12-17): desde «Mi semana», con la sesión que abrió su llave, la persona descarga su
propio registro en PDF, como lo lee la autoridad: esta semana, el mes pasado (por omisión) o los últimos 12 meses, en la
zona de su centro. Una parte por cada centro donde marcó, con el registro patronal de cada uno; sin días, la de su centro
actual dice que no tiene jornada registrada. Se arma en el momento (es de una sola persona), sin ubicación ni dispositivo,
nada lo guarda en caché y la descarga se registra en el log (`attendance.my_record_downloaded`), sin contenido.

*Quien marca en varios centros* (decisión del dueño, 2026-12-02): la semana completa de la persona va en el reporte de su
**centro base** (4.2), y cada marca de visita dice en qué centro se hizo. No aparece en el reporte del centro visitado, para
que sus horas no se cuenten dos veces. Sus días de vacaciones y permiso siguen la misma regla: van en el centro base. Lo
marcado en un centro no habilitado («fuera de su centro», 4.2) ya iba al reporte del centro base y sigue igual. «De visita en
<centro>» informa, no avisa: no cuenta a la persona entre las que tienen avisos.

*Tableta del centro* (decisión del dueño, 2026-12-02): el reporte nombra esas marcas «Tableta del centro» y dice cuándo una
aceptación (5.1) o una conformidad (5.2) se firmó con gafete y PIN. El código del gafete nunca aparece.

## 7. Conservación

**7.1** · Interpretación · el art. 804 de la LFT obliga a conservar los registros de asistencia durante la relación
laboral y un año después (dato de fuente secundaria; **falta cotejarlo con el texto vigente de la LFT**). La reforma
no fija un plazo nuevo. Humetría propone conservar **mientras dure la relación y un año después como mínimo**, y que la
empresa pueda ampliarlo; el plazo se dice en la aceptación. *Por decidir con el usuario y revisar si la STPS fija otro.* La nota de la persona en una marca sin conexión (hasta 500
caracteres) se conserva con el registro, solo la ve Recursos Humanos y nunca va a logs; las marcas sin conexión se conservan
como las marcas, sin poda en esta versión.

**7.2 La ubicación se borra al cumplir el plazo** · Humetría · cada noche, la ubicación de cada marca (coordenadas,
precisión, distancia a la zona y zona de la geocerca, 3.4) se borra cuando han pasado los meses del plazo de conservación de
**su** empresa (`retention_months`, 12 mientras no guarde su política) desde que se recibió la marca (`created_at`): una
marca recibida hace exactamente el plazo ya lo cumplió; un día antes, no. La hora, el tipo, el método (la fuerza de la
evidencia, 5.3), el centro, la marca «fuera de su centro», la de visita con su centro y las correcciones se conservan: son la prueba del registro (5.4).
Es un dato personal que, pasado el plazo, deja de hacer falta para el fin que se informó (LFPDPPP; el extracto de `../nom-037/fuentes/` no trae el artículo de conservación: **falta cotejarlo**). Las marcas siguen
siendo de solo inserción: la base de datos solo deja pasar el cambio que **vacía** las cinco columnas de la ubicación de una
marca que ya cumplió el plazo de su empresa, sin tocar ninguna otra; cualquier otro cambio, uno antes del plazo o el borrado
de una marca se rechaza. El acuerdo (5.1) lo dice; por ser texto nuevo, cada persona acepta la versión nueva en su siguiente
marca. Humi no necesita saber más: nunca lee ubicaciones. *Decisión del dueño, 2026-12-01.*

## 8. Acceso de la persona a su registro

**8.1** · Humetría · la persona ve siempre su propio registro, el detalle de cada marca y sus correcciones. La ley no lo
exige, pero sin esto no se puede hablar de «acuerdo». La persona ve en su teléfono y en Mi semana el estado de cada marca sin conexión:
guardada sin enviar, por verificar, verificada, incorrecta (con la nota de Recursos Humanos) o no aceptada (con su motivo).
Cuando su centro base exige autorizar las horas extra (2.10), Mi semana muestra en cada día con extra su estado y el motivo
de la decisión; decidir no reabre la semana confirmada.

*Tableta del centro* · Humetría · decisión del dueño, 2026-12-02 · quien marca en la tableta del centro ve ahí su semana en
curso y la anterior, y confirma u objeta (5.2). Para corregir una marca **objeta con el motivo**, y Recursos Humanos la
agrega o corrige (5.4); la tableta no tiene un formulario de corrección.

## 9. Las Disposiciones de la STPS (DOF 16/12/2026) contra Humetría

**9.1 Qué son** · Norma · publicadas el 2026-12-16, firmadas el 8-dic-2026. Texto íntegro en `fuentes/`. Sustituyen la
espera de 1.2: la STPS ya fijó el ámbito y las excepciones. La excepción es **solo de registrar de forma electrónica**: no
cambia los límites de la jornada, los descansos, el tiempo extra ni la conservación (Quinta, último párrafo), y quien está
exceptuado puede adoptar el sistema de forma voluntaria.

**9.2 Calendario** · Norma · Transitorio segundo, por **número de personas trabajadoras**: grandes (251 o más) el 1 de mayo de
2027; medianas (51 a 250) el 1 de enero de 2029; pequeñas (11 a 50) el 1 de enero de 2030. Micro (1 a 10) está exceptuada
(Quinta, I), contada **por centro de trabajo**. *Interpretación (hipótesis, sin criterio oficial):* el tramo del calendario se
mide por empresa y la excepción micro por centro; las fechas son desde cuando la obligación es exigible. La Décima Segunda
deja la interpretación a la STPS: si publica un criterio, se cambia aquí.

**9.3 Trazado** · cada disposición, su criterio y su estado el 2026-12-16 (el trabajo pendiente se hace en su PR del plan;
al llegar a producción, el estado pasa a «cumple»):

| Disposición | Exige | Criterio | Estado | Pendiente (PR del plan) |
|---|---|---|---|---|
| Tercera | entregar a la autoridad el documento electrónico con los datos de la Cuarta | 6.1 | parcial | los datos de la Cuarta en el reporte: hechos (PR 1, por llegar a producción) |
| Cuarta I | fecha, inicio y fin, horas ordinarias y extra, incidencias, descansos | 2, 3, 6.1 | parcial | incidencias más allá de vacaciones y permiso, días sin marca, pausas con inicio y fin (PR 2) |
| Cuarta II | nombre o razón social, RFC o registro patronal del patrón | 6.1 | parcial | razón social, RFC y registro patronal por centro en el CSV, el JSON y el PDF: hechos (PR 1, por llegar a producción). Toda empresa tiene RFC (la base lo exige: `not null`, `unique` y su formato), así que la Cuarta II siempre se cumple y el pendiente «sin RFC ni registro patronal» aprobado el 16 dic nunca aparecería: no se construye (2026-12-17) |
| Cuarta III | nombre, CURP y puesto de la persona | 6.1 | cumple | CURP en el CSV, el JSON, el PDF y la hoja impresa, y pendiente con su fecha en la puesta en marcha y en Humi; se captura en la ficha, el CSV de importación y «Mi ingreso», y se lee del PDF de la CURP del expediente (2026-12-17) |
| Quinta | excepciones por tamaño y actividad | 1.2, 4.1, 4.4 | falta | clasificación y excepciones por grupo (PR 3) |
| Sexta | consulta y aclaración en 15 días desde el registro | 5.2, 5.4, 8.1 | cumple | la persona corrige hasta 35 días atrás (`RequestCorrection::MAX_AGE_DAYS`); plazo de respuesta de RH, ver 9.4 (PR 8) |
| Séptima I | fecha y hora exactas automáticas | 3.3 | cumple | |
| Séptima II | identificación individual | 4, 5.1, 5.3, 5.5 | cumple | |
| Séptima III | respaldo, inalterabilidad y trazabilidad | 5.4 | cumple | lo que respondió cada persona queda en un registro de solo inserción (PR 5); la solicitud de corrección conserva su original y la decisión de RH queda en la bitácora |
| Séptima IV | seguridad y LFPDPPP | 3.4, 7.2 | parcial | aviso de privacidad (PR 7) |
| Séptima V | exportar **JSON o CSV, y PDF** | 6.1 | cumple | CSV, JSON y PDF en el servidor; la persona descarga el suyo en «Mi registro» (6.1). PR 1, por llegar a producción |
| Séptima VI | registro alternativo ante fallas, incorporado después con su fecha y hora originales | 3.3.1 | parcial | teléfono cumple; la tableta del centro no (PR 4) |
| Octava | conservar el último año y un año tras la extinción | 7.1 | cumple | alinear el texto del acuerdo (PR 7) |
| Novena | autenticidad, integridad, no repudio | 5.1, 5.2, 5.4 | cumple | el historial de respuestas ya no depende de que haya acta (PR 5) |
| Décima | biométricos estrictamente necesarios, con aviso previo | 5.1 | cumple | Humetría no captura biometría: la llave vive en el teléfono; aviso (PR 7) |
| Décima Primera I | adecuar los contratos de trabajo | 5.1 | falta | cláusula tipo (PR 7) |
| Décima Primera II | jornada híbrida | 4.2, 4.3 | parcial | modo por día (PR 6) |
| Décima Primera III | capacitar a todas las personas | | falta | material de capacitación (PR 7) |

**9.4 Decisiones del plan** · Humetría · decisión del dueño, 2026-12-16 (plan aprobado):
- **Exceptuados:** se exige registro a todos hasta que el dueño de cada empresa elija exceptuar; equivocarse al eximir pone
  en riesgo a la empresa. 1.2 y 4.4 cambian con el PR 3.
- **Tableta sin luz o internet:** bitácora local cifrada que Recursos Humanos revisa como las marcas sin conexión del
  teléfono; hoy la tableta marca solo con conexión (3.3.1, «Tableta del centro»). El diseño de seguridad va con el PR 4.
- **Conservación:** las marcas se conservan; el texto del acuerdo se cambia para decirlo en vez de prometer un plazo que el
  código no ejecuta (5.1 y 7.1; PR 7). La Octava fija un mínimo, no un máximo.
- **JSON:** la Séptima V pide JSON **o** CSV, y PDF; el CSV ya existe. El JSON no es obligatorio.
- **Plazo de respuesta de RH** a correcciones y objeciones: la Sexta no lo fija; se agrega de todos modos como control
  interno (PR 8).
- **Revisión legal** (decisión del dueño, 2026-12-16): no la hace una persona sino un agente de revisión legal (modelo
  Fable 5.2) contra fuentes oficiales (DOF, LFT, LFPDPPP), citando cada artículo. Revisa el PR 3, el aviso de privacidad,
  la cláusula de contratos y las hipótesis de abajo; lo que no pueda sostener con una fuente oficial queda como hipótesis.
- *Hipótesis por validar con revisión legal:* que los 15 días de la Sexta son naturales; que bastan identificación
  individual, bitácora de solo inserción y huella verificable para el no repudio (sin NOM-151 ni e.firma); y que los
  biométricos, por ser datos sensibles, piden además consentimiento expreso conforme a la LFPDPPP (no revisada).

**9.5 La fecha del 1 de enero de 2027** · la configuración de Asistencia (`SetupProgress::DEADLINE`) cuenta hasta el 1 de
enero de 2027, fecha de entrada en vigor; la obligación de las grandes es el 1 de mayo de 2027 y el resto, después. El texto
de esa pantalla se ajusta con el PR 3.

## Historial

- 2026-11-07 · v0.1 · borrador a partir del decreto del DOF 01/05/2026. Decisiones del usuario incorporadas: enlace
  personal con dispositivo vinculado y seguro, sin correo ni contraseña; personal de confianza como `Employee`; se
  guardan las coordenadas y la zona de la geocerca; QR rotativo y geocerca en la primera fase.
- 2026-11-07 · v0.2 · se agrega 2.9 (qué es tiempo extra en una semana), pendiente de revisión del usuario.
- 2026-11-07 · v0.3 · cambios hechos durante la construcción, por decisión del revisor o del constructor. Los marcados
  **⚠ pendiente del usuario** esperan su decisión; el código sigue lo descrito hasta entonces.
  - **2.9** (agregado en v0.2) quedó así en el cálculo: lo programado es ordinario aunque pase del máximo diario del
    art. 61; solo el máximo semanal del año lo vuelve extra. El tipo de turno **no cambia el cálculo**: un turno nocturno
    o mixto programado por encima de 7 h o 7 h 30 min no genera extra por ese motivo (la lectura estricta del art. 61 sí
    lo haría). Lo trabajado en día de descanso va aparte y no cuenta para los topes de extra. Desde v0.3 el formulario de
    horarios avisa, sin bloquear, cuando un día nocturno o mixto pasa de su máximo diario y cuando el extra de la semana
    pasa del tope semanal del año. **⚠ pendiente del usuario:** confirmar esta lectura de 2.9 y su consecuencia para los
    turnos nocturno y mixto.
  - **Sin horario** (2.9): un día con 0 minutos en el horario es día de descanso; una persona **sin horario acordado** se
    cuenta con 8 h cada día y sin día de descanso hasta que RH fije el suyo. El panel la señala con «Sin horario».
    **⚠ pendiente del usuario:** confirmar esos valores por defecto.
  - **Llaves sincronizadas** (5.1, 5.4): se aceptan las llaves de acceso que el teléfono respalda en la cuenta de la
    persona (iCloud, Google); rechazarlas impediría vincular la mayoría de los teléfonos. Consecuencia: la llave está
    ligada a la cuenta de llaves de la persona y se desbloquea con su huella, rostro o PIN, **no se puede demostrar que
    viva en un solo teléfono**. Se guarda si la llave puede respaldarse y RH lo ve por dispositivo.
  - **RH no ve el enlace de alta** (5.1): si la persona tiene correo, su enlace para vincular el teléfono solo le llega a
    ella; RH lo recibe para entregarlo en mano solo cuando la persona no tiene correo, y la bitácora dice que RH lo
    entregó y a qué dirección (enmascarada) se envió cada uno.
  - **Aviso de dispositivo vinculado** (5.1): cada vez que se vincula un dispositivo, la persona con correo recibe un aviso
    («si no fue usted, avise a RH»).
  - **Conformidad ligada a lo que se vio** (5.2): confirmar u objetar una semana lleva la huella (sha-256) de las marcas
    vigentes que la persona leyó; si cambiaron entre su lectura y su respuesta, se rechaza y vuelve a leer. La huella
    se guarda con la respuesta y en la bitácora: con las marcas de solo inserción, reconstruye exactamente lo acordado.
  - **Día abierto** (5.2): no se puede confirmar una semana mientras su última jornada siga sin marca de fin
    (`day_open`); la persona puede objetarla o pedir una corrección.
  - **Reporte** (6.1): además de lo listado, cada día dice qué se corrigió (hora reemplazada, marca anulada o agregada,
    quién la pidió y su motivo) y si la semana se confirmó con su huella; las horas se reparten con el horario vigente al
    generarlo. En pantalla se muestra un periodo de **hasta 93 días**; uno de 94 a 366 días se ofrece solo en CSV, que
    acepta **hasta 366 días** (ambos valores en `config/attendance.php`). Ver el reporte en pantalla (su primera página,
    sin búsqueda) y cada descarga van a la bitácora; ofrecer solo el CSV no lee marcas y no se anota.
  - **Centro en campo** (4.1, 4.5, 5.3), 2026-11-16, decisión del usuario: la política sigue siendo una por empresa y
    cada centro solo elige su modo; «Campo» es un método propio, no «remoto» (que es teletrabajo, NOM-037). Con buena
    ubicación cuenta como Fuerte (aprobado por el usuario); sin ubicación utilizable baja a Media (propuesta del
    constructor, **⚠ pendiente del usuario**). Se escoge que en campo el personal de confianza también marque con su
    ubicación en vez del navegador sin ubicación. El texto del acuerdo (5.1) se amplió para decir que en campo la ubicación
    se guarda aunque se marque fuera de zona; por ser texto nuevo, cada persona acepta la versión nueva en su siguiente
    marca.
  - **Conservación** (7.1): la empresa elige de 12 a **120 meses** después de terminada la relación. El tope de 120 lo
    fijó el constructor. **⚠ pendiente del usuario:** confirmar el tope (el criterio dice «ampliable», sin máximo).
- 2026-11-21 · decisiones del usuario (auditoría de flujos, casos H01, H02, H30): una objeción se resuelve con una nota
  de RH y la semana **vuelve a pendiente** (no queda «resuelta» sin respuesta de la persona); la objetada de quien se dio
  de baja sigue a la vista. Las ausencias forman parte de lo que la persona confirmó (1.3): aprobar o cancelar una ausencia
  reabre la semana, y la huella de la semana incluye sus ausencias. El reporte para la autoridad (6.1) no marca retardo
  en un día con ausencia aprobada (2.6), dice «Vacaciones» o «Permiso» (nunca el tipo de permiso) y señala «Marcó durante
  una ausencia».
- 2026-11-23 · v0.4 · **2.6** agrega la vigencia del horario por fecha de inicio (decisión del dueño); el cambio de horario y
  el de centro, puesto, área o nivel del expediente quedan en la bitácora con su antes y su después.
- 2026-11-24 · v0.5 · **marcas sin conexión** (propuesta del diseño `docs/superpowers/specs/2026-11-20-worker-pwa-offline-design.md`;
  cada punto marcado **⚠ pendiente del usuario** espera su decisión y el código sigue lo descrito hasta entonces):
  - **3.3 y 3.3.1**: la hora de una marca en línea la pone el servidor; la de una marca sin conexión la declara la persona y el
    servidor la acota. **⚠ pendiente del usuario:** los umbrales de 240 minutos, 30 minutos, 72 horas y 35 días.
  - **3.2, 3.4, 4.2, 2.3, 2.6, 2.9, 5.1, 5.3, 5.4, 6.1, 7.1, 8.1**: lo que cambia para la marca sin conexión (se escribe en
    cada criterio).
  - **5.1**: el plan B con una llave propia del teléfono, con evidencia media. **⚠ pendiente del usuario.** Texto del acuerdo
    nuevo: **⚠ pendiente del usuario.**
  - **5.2**: el bloqueo por días sin cubrir vale para las empresas con Vacaciones y permisos (decisión del dueño, 2026-11-24). Una marca sin conexión que
    llega a una semana objetada la deja objetada. **⚠ pendiente del usuario.**
- 2026-11-25 · v0.6 · **4.2.1** el QR se exige por tipo de marca: entrada y salida por omisión; salida a comer y regreso, opcional
  (decisión del dueño, 2026-11-25).
- 2026-11-30 · v0.7 · cierre de la auditoría de 2026-11-30 (decisiones D1 y D6 del dueño):
  - **2.9**: el turno nocturno es ordinario hasta 7 h al día y el mixto hasta 7 h 30 min; lo que pase es tiempo extra (D6).
    Se quita el «pendiente» de 2.9 sobre los turnos nocturno y mixto.
  - **5.2**: se agrega «Salida olvidada»: tras 16 h abierta, la jornada admite una entrada nueva y queda sin salida, sin horas
    extra, para corrección (D1).
  - **2.1**: una semana que cruza el 1 de enero toma los límites del año de su domingo.
  - **2.5 y 2.9**: el reporte señala el domingo trabajado (prima dominical, art. 71) y el festivo trabajado (art. 75).
  - **2.5**: un horario sin día de descanso no se guarda (art. 69).
  - **3.3.1**: una marca sin conexión declarada antes de la baja de la persona se acepta aunque llegue después: la baja revoca
    sus llaves al instante y la firma prueba que marcó antes. Una declarada después de la baja se rechaza.
  - **5.4**: Recursos Humanos puede **agregar** una marca que falta, sin solicitud previa y siempre con su nota (también a
    quien se dio de baja, que ya no puede pedirla): es una marca nueva de corrección, a la hora local de su centro, que no
    deja el día en desorden ni cae en el futuro; reabre las semanas que toca y queda en la bitácora a nombre de quien la agregó.
  - **2.6 y 2.9**: quien no tiene horario descansa el domingo (art. 69), y un domingo trabajado es descanso trabajado (art. 73).
    Se resuelve el «pendiente» de v0.3 sobre «Sin horario».
- 2026-12-01 · v0.8 · **6.1**: un día de vacaciones o permiso sin marcas es una fila del reporte, una por día, con
  «Vacaciones» o «Permiso» y sin horas (decisión del dueño). Antes el reporte solo tenía días con marca y un día ausente
  no aparecía, así que a la autoridad le faltaba la razón de la falta. La marca hecha estando ausente solo se señala en el
  reporte, sin bloquear ni avisar (decisión del dueño). Una semana que se reabre porque se aprobó o canceló una ausencia le
  avisa a la persona que está lista para confirmar otra vez (el mismo aviso de semana por confirmar): nada más le decía que
  su semana cambió.
- 2026-12-01 · v0.9 · marcas sin conexión:
  - **3.3.1** (decisión del dueño, 2026-12-01): se quita el tope de 72 h. Pasado el tope contaba la cota probada (la hora del
    boleto): un lunes sin señal tras un boleto del viernes a las 18:00, entregado el lunes a las 19:10, contaba la entrada el
    viernes a las 18:00 y su salida se rechazaba (el día parecía abierto más de 16 h): el lunes quedaba en 0 minutos. Un fin de
    semana normal rebasa las 72 h, así que la regla castigaba al caso honesto más común. Ahora cuenta siempre la hora declarada
    acotada (nunca antes del boleto ni de la marca anterior, nunca después de la recepción ni de la marca siguiente) con la
    bandera `wide_interval` para Recursos Humanos, y el orden del día se juzga a la hora contada. Lo que una hora falsa puede
    ganar con un boleto viejo queda acotado por las marcas vecinas, el horizonte de 35 días y la bandera. Se quita
    `attendance.offline.count_declared_max_hours`.
  - **3.3.1 y 3.4**: sin conexión la posición se trata como en línea. Antes se guardaba la de quien teletrabaja o marca como
    personal de confianza desde el navegador (4.3 y 4.4 dicen que no hay geocerca) y en un centro en campo toda marca salía
    «fuera de zona» o «sin zonas configuradas», aunque en campo no se pide zona (4.5). Es un dato personal que no se necesita.
  - **5.4**: la revisión «Incorrecta» sin hora ya no anula una marca que dejaría el día abierto o en desorden con marcas
    después, igual que la corrección directa; antes la anulaba y el día quedaba roto.
- 2026-12-01 · v0.10 · **5.4** (decisión del dueño, 2026-12-01): separación de funciones, «Nadie decide sobre su propio
  registro». Antes, una persona de Recursos Humanos que también es trabajadora podía aprobar su propia corrección, agregarse
  la salida que olvidó, verificar su propia marca sin conexión, resolver su propia objeción o cambiarse el horario: el registro
  decía que lo corrigió «Recursos Humanos», pero el control no existía. Se bloquea lo propio; la excepción del dueño solo
  cuando nadie más puede decidir, con la marca de autoaprobado en la bitácora, es la opción más segura que no deja a la
  empresa sin salida.
- 2026-12-01 · v0.11 · **7.2** la ubicación de cada marca se borra al cumplir el plazo de conservación de su empresa; la base
  de datos solo permite ese cambio (decisión del dueño). **3.4** y el texto del acuerdo (5.1) lo dicen.
- 2026-12-01 · v0.12 · hallazgos menores de la auditoría de asistencia:
  - **2.5 y 2.9** (M1): el domingo y el festivo trabajados se señalan por los minutos trabajados en cada día natural. Antes se
    juzgaban por la fecha en que empezó la jornada, así que un turno del sábado 22:00 al domingo 06:00 salía sin prima dominical
    (seis horas trabajadas en domingo, art. 71) y uno que entraba a un festivo, sin el doble del art. 75. El turno nocturno que
    empieza en domingo sigue señalado: trabaja en domingo sus primeras horas.
  - **6.1** (M5): ver el reporte en pantalla va a la bitácora con cualquier página, búsqueda o filtro. Antes solo la primera
    página sin búsqueda ni filtro, así que abrirlo en la página 2, con `q` o con «con avisos» no dejaba rastro de una acción
    sensible. Para no anotar cada página, se anota una vez por persona, centro y periodo cada 30 minutos.
  - **5.4** (bajo): la marca que falta, agregada al aprobar la solicitud de la persona, va al centro y la zona de su día, como
    ya lo hacía la que agrega Recursos Humanos directamente (v0.7). Antes iba al centro de hoy, y quien se había cambiado de
    centro veía su día partido entre dos reportes y leído en otra zona.
  - **Humi** (M7): Humi dice «Al día» solo si además todos los centros que lo necesitan tienen zona, nadie rebasó un tope de
    los arts. 66 y 68 la semana que terminó y nadie activo la dejó sin confirmar (5.2): sin conformidad el registro pierde la
    prueba plena (1.3). Solo conteos, nunca quién.
  - **Panel** (M4): el rol de solo consulta ve que una semana se objetó, pero no el motivo de la persona ni la nota de RH,
    igual que en las correcciones: es texto libre que puede ser médico.
  - **4.2** (M6): guardar una zona deja en la bitácora y el log su radio, el que tenía y si su punto se movió; nunca sus
    coordenadas. Antes solo los ids, así que no se podía saber si una zona se agrandó después de una marca dudosa. Una zona
    nunca cambia de centro, así que su centro anterior es siempre el mismo.
  - **Cierre nocturno** (bajos): un cierre que la cola rechaza o que falla todos sus intentos devuelve su turno y el siguiente
    tic de ese día lo vuelve a encolar; antes el día quedaba sin cerrar (sin el aviso de salida olvidada). Y para encontrar las
    empresas por cerrar se leen solo las marcas de los últimos 15 días, no la tabla entera cada 15 minutos.
- 2026-12-02 · v0.13 · enmiendas A, B, C y D, aprobadas por el dueño una por una (2026-12-02):
  - **A. Reglas por centro** (4.1, 4.2, 4.2.1, 4.5, 3.3.1): con el permiso «Los centros pueden cambiarla», que solo el dueño
    enciende, un centro hereda o tiene propias tres reglas: fuera de zona, QR al entrar y salir, QR en la comida. Aflojar pide
    motivo y va a la bitácora con su antes y su después; un centro sin zonas no deja de exigir el QR; en campo no aplican; sin
    conexión la marca se señala según su centro. Antes, «un centro solo puede cambiar cómo se marca en él».
  - **B. Personas que marcan en varios centros** (2.6, 4.2, 6.1): centro base más hasta 3 centros habilitados, marca «De
    visita» informativa, días y semanas en la zona del centro base, la semana completa en el reporte del centro base.
    Como consecuencia, al construirla (2026-12-02): **2.5** decía que cada día natural se lee «en la zona donde empezó cada
    tramo», y el código leía una marca de otro centro a la hora de ese centro; para una visita a un centro habilitado manda
    2.6 (la zona del centro base) y 2.5 lo dice. Lo marcado en un centro no habilitado sigue a la hora de ese centro. **4.2**
    dice cómo se reconoce el centro de la visita (su QR o su zona) y qué pasa al cambiar de base o archivar un centro; **5.4**,
    que la marca agregada y la corrección conservan la visita y que nadie cambia sus propios centros habilitados; **7.2**, que
    la visita se conserva al borrar la ubicación; **6.1**, que lo «fuera de su centro» no cambia y que «De visita» informa.
  - **C. Tableta del centro con gafete y PIN** (3.3.1, 3.4, 4.2, 4.4, 5.1, 5.2, 5.3, 5.4, 5.5 nuevo, 6.1, 8.1): quien no usa
    teléfono marca, acepta el acuerdo y confirma u objeta su semana en la tableta, con gafete y PIN de 6 números; solo con
    conexión, sin ubicación, evidencia Media.
  - **D. Texto nuevo del acuerdo** (5.1): las frases de la tableta y «con su dispositivo»; se publica como versión nueva
    junto con la tableta.
  - **1.3** (redacción, sin regla nueva): la aceptación se da antes de la primera marca, con la llave o con gafete y PIN, como
    ya dicen 5.1 y la enmienda C. Decía «al vincular su dispositivo», que no era así desde que se acepta al marcar.
- 2026-12-02 · v0.14 · **2.6** (decisión del dueño, 2026-12-02): el retardo de un día cuya entrada fue de visita en un centro
  habilitado se mide con el reloj del centro visitado. Antes se medía con el del centro base, y quien vive en la Ciudad de
  México y llegaba puntual a Tijuana aparecía con dos horas de retardo. Los días, las semanas y las horas siguen en la zona
  del centro base; «Sin llegar» en «Hoy» sigue con el reloj del centro base.
- 2026-12-04 · v0.15 · **5.4** (decisión del dueño, 2026-12-04): la corrección se pide y se resuelve por día completo, se
  valida como quedaría el día y se avisa una sola vez. Cada marca sigue siendo una corrección nueva; el texto del acuerdo no
  cambia. Se pide así porque, solicitud por solicitud, un día con varias marcas mal no se podía corregir: cada una por
  separado quedaba en desorden con las otras.
- 2026-12-05 · v0.16 · reglas de asistencia (decisiones del dueño, 2026-12-04 y 2026-12-05): **2.3**, los topes legales no
  se configuran, pero la empresa o un centro pueden añadir un tope interno semanal, igual o menor, que solo avisa; **2.6**,
  la pantalla dice desde qué minuto hay retardo; **2.10** (nuevo), la autorización de horas extra como estado del día que no
  quita horas: todo lo trabajado se registra, se muestra y entra al reporte; **4.1**, la tolerancia, la autorización y el
  tope interno se suman a las reglas que un centro puede cambiar y manda el centro base (antes la tolerancia era pareja para
  todos); **4.5**, esas tres sí aplican en campo; **5.4**, nadie decide sobre sus propias horas extra; **6.1**, la columna
  y la etiqueta de la autorización en el reporte; **8.1**, Mi semana muestra el estado y el motivo. El texto del acuerdo
  (5.1) no cambia: no cambia lo que se registra.
- 2026-12-07 · v0.17 · **llave del teléfono de la app** (decisión del dueño del 2026-12-04; diseño
  `docs/superpowers/specs/2026-12-03-worker-native-app-design.md`):
  - **5.1**: la llave del teléfono, registrada solo con invitación de Recursos Humanos y una activa por persona, sustituye a
    la passkey en la app; queda escrito el texto del acuerdo que se publica cuando la app permita marcar.
  - **5.3**: cuenta como identidad fuerte; el plan B del portal web sigue siendo media. Sin atestación de la tienda en la
    primera versión.
  - Pendiente: **4.3 y 4.4** (nadie marcará desde computadora ni navegador) se enmiendan con la etapa de asistencia de la
    app; hasta el corte rigen como están.
- 2026-12-07 · v0.18 · **5.2**, «Regresé a trabajar» (decisión del dueño, 2026-12-04/07): una entrada nueva tras una
  jornada cerrada es un regreso si cae en el mismo día de jornada o antes de 8 h sin estar a ±4 h de la entrada de otro día; con
  conexión pide un motivo, sin conexión y en la tableta nunca se rechaza; el servidor calcula la señal y solo guarda el
  motivo, que lee quien administra Asistencia. **5.1**, el texto del acuerdo lo dice en *Qué se guarda*: versión nueva,
  todos vuelven a aceptar.
- 2026-12-10 · v0.19 · **3.4**, «Ninguna marca sin ubicación» (decisión del dueño, 2026-12-10): una marca desde el teléfono o
  el portal sin coordenadas no se toma, en tienda y en campo, con conexión (`no_location`) o sin ella (`no_position`, que
  pasa de señal a motivo de rechazo en **3.3.1**). Cambia la propuesta del constructor del 2026-11-16 (4.5, 5.3) que tomaba
  en campo una marca sin ubicación como «Media»; una lectura imprecisa sigue tomándose así. Antes también se tomaban sin
  ubicación la marca con QR en un centro sin zonas, la de QR con «permitir y señalar», la de QR de otro centro y la del
  personal de confianza desde el navegador (**4.4**: ahora se pide y se guarda, sin bloquear por zona). Siguen sin ubicación
  solo el teletrabajo, por privacidad (decisión del dueño). La **tableta del centro** guarda ahora la ubicación de la tableta
  en cada marca y sin ella no marca (decisión del dueño, 2026-12-10). **5.1**: el acuerdo lo dice en *Qué se guarda* («En la
  tableta se guarda en qué pantalla marcó y la ubicación de la tableta…; sin ubicación no se registra la marca, salvo en
  teletrabajo»): versión nueva, todos vuelven a aceptar.
- 2026-12-16 · v0.20 · **9** (nuevo): la STPS publicó las Disposiciones (DOF 16/12/2026); se copian a `fuentes/` y se traza
  cada una contra los criterios, con las decisiones del plan aprobado por el dueño. **Encabezado**: ya no se espera a la STPS.
  No cambia ningún comportamiento: 1.2, 4.1 y 4.4 siguen como están hasta el PR 3.
- 2026-12-16 · v0.21 · **5.4**, «Lo que respondió cada persona» (decisión del dueño, 2026-12-16): cada respuesta a una semana se guarda además en un registro de solo inserción. **9.3**: Séptima III y Novena pasan a «cumple».
- 2026-12-17 · v0.23 · **6.1**: dónde se captura la CURP (ficha, CSV, «Mi ingreso») y su lectura del PDF del expediente. **9.3**: Cuarta III, al día.
- 2026-12-16 · v0.22 · **6.1**, «Quién es el patrón y quién la persona» y «Los archivos» (decisiones del dueño, 2026-12-16): razón social, RFC, registro patronal y CURP en el reporte; JSON y PDF preparado en el servidor con folio y huella. **9.3**: Tercera, Cuarta II y III y Séptima V, al día.
- 2026-12-17 · v0.24 · **6.1**, «Mi registro»: la persona descarga su propio registro en PDF. **9.3**: Séptima V pasa a «cumple».

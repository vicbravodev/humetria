# Reglas de asistencia: retardo, autorización de horas extra y tope interno

Estado: **Aprobado por Victor** (2026-12-04) · 2026-12-04 · [Lienzo de pantallas](https://claude.ai/artifact/756P7zGXKQQ9DvEKEMQdFF)

## Intención

Victor vio en el reloj checador de Worky una tarjeta de «Reglas de asistencia» y pidió cubrir lo que nos falta: decir
desde cuándo hay retardo, manejar horas extra con o sin autorización y un tope semanal de horas extra que se active, se
desactive y tenga sus horas. Aprobó las tres recomendaciones de abajo.

## Objetivos

1. La política dice desde qué minuto hay retardo.
2. La empresa puede exigir autorización de horas extra: cada día con extra queda pendiente, autorizado o no autorizado.
3. La empresa puede fijar un tope interno semanal de horas extra, que solo avisa.

## No objetivos

- Solicitar autorización **antes** de trabajar el extra (queda para después).
- Un segundo umbral de retardo, sanciones, descuentos o faltas.
- Reglas por área o turno.
- Calcular pagos o mandar algo a nómina.

## Anti-objetivos

- Que una hora trabajada desaparezca o se reste del registro, de «Mi semana» o del reporte para la autoridad.
- Que apagar el tope interno apague un aviso legal o cambie el pago doble y triple.

## Hoy

- Tolerancia: `late_tolerance_minutes` (10, de 0 a 120). `WorkedDay` marca retardo cuando los minutos pasan de ella.
- Horas extra: `HoursCalculator` las cuenta por semana (criterio 2.9) y no se guardan: se calculan al leer.
- Tope legal por año en `LegalLimits`, con avisos (criterio 2.3). No hay tope propio ni autorización.

## Enfoques

Para la cola de días por autorizar, dado que las horas extra no se guardan:

- **A. Calcular al leer, una semana a la vez.** Siempre exacto, sin tabla nueva de días. No permite una cola de todas las
  semanas, ni paginarla en la base, y el contador de Pendientes tendría que calcular a toda la empresa en cada visita.
- **B. Guardar los días con extra y sincronizarlos** (elegido por el constructor). La cola pagina y busca en el servidor y
  Pendientes solo cuenta. A cambio, la cola puede ir hasta un día atrás de una marca nueva.

Para las reglas de producto, Victor eligió: mostrar el minuto de retardo (no un segundo umbral); autorización como estado
que no quita horas (no ocultarlas); tope interno que avisa (no que bloquea).

## Diseño

### Dónde vive y cómo convive con los centros

La base vive en la política de la empresa (Asistencia › Ajustes › Política), en la misma forma y la misma barra de
guardar: la tolerancia ya está en «Plazos y márgenes»; la autorización y el tope van en un bloque nuevo «Horas extra».

**Un centro puede tener las suyas** (decisión de Victor, 2026-12-04), con el mismo permiso y la misma mecánica que fuera
de zona y QR (criterio 4.1): solo si el dueño enciende «Los centros pueden cambiarla», quien administra Asistencia deja
en la página del centro, bajo «Reglas de este centro», cada regla **De la empresa** o propia:

- Autorización de horas extra: De la empresa / Se exige / No se exige.
- Tope interno: De la empresa / de 1 h al tope legal del año / Sin tope.

Aflojar (dejar de exigir, subir o quitar el tope) pide un motivo y queda en la bitácora; apretar se guarda al momento.
Apagado el permiso, todos vuelven a la empresa y lo propio se conserva sin aplicar. A diferencia de zona y QR, estas dos
**sí aplican en un centro en campo**.

**Manda el centro base de la persona** (4.2), el mismo donde vive su semana y su reporte (6.1): marcar de visita en otro
centro no cambia su regla, así que nadie tiene dos en una semana. Se lee con el centro base y la regla de hoy, también en
semanas pasadas. Los días con extra se sincronizan cuando la empresa o algún centro exige autorización; la cola, el
reporte y las páginas muestran el estado solo de quien su centro base la exige hoy.

**La tolerancia de retardo también puede ser del centro** (decisión de Victor, 2026-12-04; cambia la del 2026-12-02 en
4.1, que la dejaba pareja para todos): De la empresa / propia, de 0 a 120 minutos. Subirla es aflojar y pide motivo. Manda
el centro base, también en un día de visita (la hora se sigue midiendo con el reloj del centro visitado, 2.6) y en un
centro en campo. Se lee con su valor de hoy en todo lo que hoy usa la de la empresa: Mi semana, la página de la persona,
«Hoy» y el reporte para la autoridad. La pista dice el minuto de retardo que resulta.

Conservación, precisión de la ubicación y personal de confianza siguen siendo de la empresa.

### 1. Retardo

La pista de «Tolerancia de retardo» dice: «Retardo a partir del minuto N+1. Solo se muestra: Humetria no descuenta tiempo
ni marca faltas.» N sigue lo que se está editando. El cálculo no cambia; solo puede ser distinta por centro (ver arriba). Apagar la tolerancia es poner 0.

### 2. Autorización de horas extra

**Política.** Interruptor «Las horas extra requieren autorización», apagado por omisión. Lo cambia quien administra
Asistencia y queda en la bitácora con el resto de la política. No tiene fecha de inicio (decisión de Victor,
2026-12-04: aún no hay clientes): encendido aplica a **todos** los días con extra, también los anteriores, que quedan por
autorizar. Al encenderlo se sincroniza en cola todo el historial de la empresa. Apagado conserva las decisiones y deja de
mostrarlas; al volver a encenderlo vuelven.

**Qué se autoriza.** El tiempo extra de un día tal como lo cuenta el criterio 2.9 (también el que nace de pasar el máximo
semanal ordinario). El día completo: no hay autorización parcial. El trabajo en descanso va aparte y no pide
autorización. Un día todavía abierto o sin salida no tiene extra que decidir.

**Estados.** Pendiente (sin decisión), Autorizado, No autorizado. Decidir pide un motivo. Se puede cambiar una decisión;
las decisiones son de solo inserción y manda la última. Una decisión guarda los minutos que se decidieron: si una
corrección o un cambio de horario cambia los minutos del día, el día vuelve a Pendiente.

**Quién.** Quien administra Asistencia (dueño y RH); `viewer` lee el estado, no el motivo. Nadie decide sobre su propio registro, con la misma excepción
de dueño único de 5.4; al decidir varias filas, las propias se saltan y se dicen aparte (decisión del constructor).

**Dónde decide RH.**
- Página «Horas extra» en Asistencia: pestañas Pendientes y Decididas con conteo, paginada y con búsqueda en el servidor;
  cada fila dice persona, centro, fecha, minutos extra y estado. Autorizar o no autorizar una fila o las seleccionadas,
  con un motivo. Solo aparece cuando la empresa o algún centro la exige.
- La página de la persona muestra el estado en cada día con extra y permite decidir ahí.
- Pendientes de la empresa muestra una sola fila «N días de horas extra por autorizar» que abre la cola, ordenada del más
  antiguo al más nuevo (decisión de Victor, 2026-12-05: al aplicar a todo el historial, una fila por día escondería lo demás).
- Una fila de la cola cuya semana pasa el tope interno dice «Pasó tu tope de N h» (decisión de Victor, 2026-12-05).

**Sincronización.** Una acción recalcula los días con extra de una persona en una semana y deja su fila al día. Corre cada
noche para las empresas donde la empresa o algún centro la exige (las últimas 5 semanas), al corregir, anular o aceptar una marca, y
desde la fecha de inicio del horario cuando este se cambia hacia atrás.
Al decidir se recalcula en vivo: si los minutos cambiaron, se actualiza la fila y se rechaza con «El día cambió, revísalo
otra vez». El reporte y las páginas de la persona calculan en vivo y solo leen de la tabla la decisión.

**Qué ve la persona.** «Mi semana» muestra, en cada día con extra, su estado y el motivo de la decisión. Decidir no
reabre una semana confirmada: la autorización no es parte de lo marcado. La tableta del centro no cambia.

**Aviso.** Cuando un día queda «No autorizado» la persona recibe un aviso como el de una corrección contestada, uno por
persona aunque sean varios días (aprobado por Victor, 2026-12-04). Autorizar no avisa. El aviso no lleva el motivo.

**Reporte para la autoridad.** Una columna al final del CSV y un aviso en pantalla e impreso: «Extra autorizado», «Extra
no autorizado» o «Extra por autorizar». Sin el motivo. Es información, no un aviso (decisión del constructor): no cuenta
a la persona «con avisos», no entra en los filtros ni totales de avisos y en el CSV va solo en la columna nueva. Con la
autorización sin exigir en el centro base el reporte queda igual que hoy (la columna va vacía). Las horas ordinarias, dobles y triples no cambian.

**Rastro.** Cada decisión va al log y a la bitácora (`attendance.overtime_decided`), con empleado, fecha, decisión y
minutos; el motivo no va al log.

### 3. Tope interno

**Política.** Interruptor «Tope interno de horas extra» y horas enteras, de 1 al tope legal del año en curso. Apagado por
omisión (se guarda vacío).

**Aviso.** Una semana lo rebasa cuando su extra pasa del tope (6:00 con tope de 6 no; 6:01 sí). Se muestra en el resumen
de Asistencia (cuántas personas), en las filas de la semana de la persona en el panel y en su página, como «Pasó tu tope
de N h», con un tono distinto al aviso legal. No bloquea marcas, no va al reporte para la autoridad ni a «Mi semana».

El tope interno se lee con su valor de hoy, también en semanas pasadas, como la tolerancia.

Los avisos legales (80 % del tope del año, rebasarlo, art. 66 y 68) no cambian.

### 4. Humi

El lector de Asistencia dice, en conteos: días de horas extra por autorizar (si la empresa lo exige) y personas que esta
semana pasaron el tope interno (si hay tope). Nunca quiénes ni motivos. Los días por autorizar dejan a Asistencia
«Pendiente» y enlazan a «Horas extra»; el tope interno solo informa (decisión del constructor).

### 5. Criterios (`docs/normas/jornada/criterios.md`, v0.16)

- 2.3: los topes **legales** no se configuran; la empresa puede añadir un tope interno, igual o menor, que solo avisa.
- 2.10 (nuevo, Humetría, decisión del dueño 2026-12-04): la autorización de horas extra como se describe en 2. Todo lo
  trabajado se registra, se muestra y entra al reporte, esté autorizado o no.
- 4.1: la tolerancia, la autorización y el tope interno se suman a las reglas que un centro puede cambiar; manda el
  centro base. Se retira la tolerancia de lo que «debe ser parejo para todos».
- 2.6: la pantalla dice el minuto desde el que hay retardo.
- 6.1: la columna y los avisos de autorización.

El texto del acuerdo (5.1) no cambia: no cambia lo que se registra.

## Datos

- Política: `overtime_requires_authorization` (booleano, apagado), `internal_overtime_cap_hours` (entero, nulo =
  apagado, con `check` positivo).
- Reglas del centro (donde hoy viven las de zona y QR): tolerancia (entero, nulo = hereda), autorización (booleano, nulo = hereda) y horas del tope (entero,
  nulo = hereda, 0 = sin tope).
- Días con extra: empresa, empleado, fecha, minutos; único por empresa, empleado y fecha.
- Decisiones: empresa, empleado, fecha, minutos decididos, decisión, motivo, quién, cuándo; solo inserción (trigger).
- Todas con `tenant_id` y `BelongsToCurrentTenant`.

## Restricciones

Las de CLAUDE.md: TDD, PHPStan max, módulo `Attendance` sin importar internos ajenos, listas paginadas, consultas fijas en
pantallas críticas, prueba de humo de navegador para la página nueva, claro, oscuro y 375 px, lienzo del design system
antes de programar.

## A criterio del constructor

Nombres de clases, tablas y rutas; la forma de los componentes dentro del lienzo aprobado; en qué orden van los commits.

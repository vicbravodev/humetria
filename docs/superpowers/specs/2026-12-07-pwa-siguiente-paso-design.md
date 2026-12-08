# PWA de la persona: el siguiente paso, y verificar solo para actuar

2026-12-07 · Estado: **aprobado** por el dueño (2026-12-07) · Lienzo: https://claude.ai/artifact/6HktoiipwKGVq4J6YeyoZt

## 1. Problema

Marcar firma cada petición y no abre sesión, así que: «Marcar» vive como pestaña aparte; la misma persona ve a veces un
botón y a veces cuatro; «Mi semana» pide verificación en cada cambio de semana; y los botones no ayudan a elegir.

Regla del rediseño: **ver pide identificarse una vez; actuar (marcar, pedir, confirmar) pide verificación.**

## 2. Navegación

- Barra: **Inicio · Mi semana · Pendientes · Cuenta**. Sin asistencia: Inicio · Pendientes · Cuenta. Sin saber quién es no hay barra.
- Reconocida sin sesión: la barra se ve, sin conteo; Mi semana, Pendientes y Cuenta piden identificarse una vez.
- Con asistencia, **Inicio es Marcar**: `GET /me/{slug}` con sesión redirige a `/me/{slug}/punch`, que muestra el estado del
  día, el siguiente paso, «Lo que le espera» y la barra. Sin asistencia, el inicio de hoy.
- Pendientes y Cuenta dejan de ser pestañas en memoria: `/me/{slug}/pending` y `/me/{slug}/account`.
- Pendientes suma la semana por confirmar y el acuerdo sin firmar. Cuenta pierde «Mis marcas».

## 3. Sesión

- Una firma verificada al marcar o al leer la semana **abre la sesión de la persona**, igual que entrar con su llave
  (mismas caducidades: 30 min sin uso, 8 h; cuenta como prueba reciente). Si ya había sesión de llave de esa persona,
  solo se renueva la prueba; una sesión de enlace pasa a ser de llave.
- La tableta del centro y la entrega sin conexión **nunca** abren sesión ni recuerdan a nadie.
- Con sesión abierta con llave, «Mi semana» muestra y cambia de semana sin verificar. Una sesión abierta con enlace de
  correo no basta. Confirmar, objetar y pedir corrección siguen firmando.
- El teléfono **recuerda el nombre 30 días** (cookie cifrada, solo de esa empresa). La deja toda sesión abierta con
  llave, atada a esa llave: si la llave se revoca (RH, «No fui yo») o la persona se da de baja, deja de saludar. La cookie saluda, dice el estado (trabajando, en la comida, terminada) y ofrece el siguiente paso con sus
  avisos: no abre sesión, no enseña horas, marcas ni semana, no sirve para firmar el acuerdo.
- Como la sesión cae a los 30 min sin uso, **reconocida sin sesión es la pantalla de todos los días** (tablero 2).
- `/me/{slug}` sin sesión sigue siendo la pantalla de entrada, que no nombra a nadie. La pestaña Inicio apunta a Marcar.
- Quien se identifica desde Pendientes o Cuenta vuelve a esa página.
- «No soy {nombre}» borra la cookie, lo recordado **y cierra la sesión**. «Salir» también olvida el nombre.

## 4. El siguiente paso

Margen: **60 min** trabajados por cumplir la jornada del horario (`minutes_by_weekday` del día en que entró).

| Estado | Botón grande | Opción chica | Confirma |
|---|---|---|---|
| Sin marcas | Marcar entrada | — | — |
| Trabajando, sin pausa, faltan > 60 min | Salir a comer | Marcar salida | salida |
| Trabajando, sin pausa, faltan ≤ 60 min | Marcar salida | Salir a comer | — |
| En la comida | Regresar de comer | Terminar mi jornada | siempre |
| De regreso | Marcar salida | Otra pausa | salida y pausa si faltan > 60 min |
| Jornada terminada (dentro de la ventana de regreso) | — | Regresé a trabajar | formulario |
| Sin horario (o día de descanso) | como arriba sin margen: tras entrar, Salir a comer | | solo desde la comida |

- La confirmación ofrece «No, volver» y **no** cuesta otra verificación. Con sesión dice cuánto lleva («Lleva 3 h 10 min
  de 8 h»); sin sesión, «Todavía no completa su jornada».
- Los botones y los avisos son **los mismos con y sin sesión**: el servidor manda si falta más de 60 min (sí, no o sin
  horario), no las horas. La pantalla se actualiza al volver a ella.
- Teléfono que no la conoce (nuevo, o tras «Salir» o «No soy»): **un solo botón, «Identificarme»** (la entrada con llave
  de hoy); después, su siguiente paso. Ya no se adivina qué marcar. **Hasta saber quién es no se enseña nada más**: ni
  botones de marca, ni Mi semana, ni «Sobre su ubicación», ni «¿Puedo marcar sin internet?», ni la barra. Lo único
  aparte es «¿Aún no tiene su llave?»: pida a Recursos Humanos su enlace (un enlace por correo pedido por la persona deja
  ver su portal, pero no crear la llave ni, por tanto, marcar).
- Sin internet: el siguiente paso según lo último que supo el teléfono y «Otra marca»; sin ese dato, Entrada y Salida con
  «Marcas de comida» plegado (el teléfono no puede preguntar a nadie). Nada se bloquea.
- Falta el acuerdo (con sesión; sin ella, aparece al intentar marcar, que ya la abre): se lee y firma **antes** de ver los botones.
- Los centros con código QR conservan el paso de escanear.
- Ningún botón nombra un método ni lleva ícono de huella; las explicaciones dicen «su huella, su rostro o su PIN».

## 5. «Regresé a trabajar»

Enmienda de la norma (criterio 5.2, versión 0.17), antes del código.

Una entrada nueva, tras una jornada **cerrada** con su salida, es regreso si pasa una:

1. cae en el mismo día de jornada que la cerrada; o
2. pasaron **menos de 8 h** desde la salida y no está a ±4 h de la hora de entrada de la jornada de otro día.

El «día de jornada» de un instante es la fecha cuya hora de entrada del horario queda a ±4 h; si ninguna, su fecha local.
Una jornada con la salida olvidada (16 h) no está cerrada.

| Horario | Entró | Salió | Vuelve | ¿Regreso? |
|---|---|---|---|---|
| 9:00 | lun 9:00 | lun 18:00 | lun 20:00 | Sí |
| 9:00 | lun 9:00 | lun 18:00 | mar 9:00 | No |
| 22:00 | lun 22:00 | mar 06:00 | mar 07:00 | Sí |
| 22:00 | lun 22:00 | mar 06:00 | mar 22:00 | No |
| sin hora | lun 23:00 | mar 08:00 | mar 22:00 | No |
| sin hora | mar 00:30 | mar 08:00 | mar 22:00 | Sí (límite conocido: RH captura la hora de entrada) |

- En el teléfono con conexión: motivo obligatorio de 1 a 500 caracteres; sin él, `return_reason_required` y se abre el
  formulario. En una entrada que no es regreso el motivo se descarta.
- Sin conexión y en la tableta **nunca se rechaza**: sin conexión el motivo viaja en la nota de la marca.
- La señal «Regresó a trabajar» la **calcula el servidor** sobre las marcas vigentes; solo el motivo se guarda.
- El motivo lo lee quien administra Asistencia; quien solo consulta ve la señal. Reporte a la autoridad y CSV: solo la
  señal. Humi: solo el conteo. Nunca a logs ni bitácora.
- Texto nuevo del acuerdo, en «Qué se guarda»: «Si después de marcar su salida regresa a trabajar el mismo día, se guarda
  el motivo que usted escriba; lo ve Recursos Humanos.» → **versión nueva: todos vuelven a firmar.**

## 6. Fuera de alcance

La app nativa, las pantallas de la tableta, el marcaje por WhatsApp y el formulario de corrección.

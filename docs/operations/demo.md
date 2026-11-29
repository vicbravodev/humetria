# Manual de operación: la empresa demo

Para quien vende con la demo y para quien la opera. Se lee en cinco minutos: quien presenta puede parar al terminar
§5; lo que va bajo «Para quien opera» es de ingeniería. El diseño está en
`docs/superpowers/specs/2026-11-16-demo-company-design.md`.

## 1. Qué es y dónde vive

**Manufacturas Alba del Bajío, S.A. de C.V.**: una empresa ficticia de unas 180 personas en 4 centros (Sucursal
Monterrey, Oficinas Querétaro, Centro de distribución y Planta Querétaro) que ya usa Humetria. Cuenta **una sola
historia** que cruza los módulos: una evaluación NOM-035 de hace unos 6 meses con riesgo alto en el turno nocturno de la
planta, el programa de intervención que siguió, pulsos de clima que mejoran, asistencia con las horas extra de ese turno,
denuncias en estados distintos, vacaciones, compensación, políticas con acuses, Ley Silla en las oficinas, teletrabajo,
reclutamiento (dos vacantes y una requisición) y el expediente de ingreso a medias de la persona contratada más reciente.
Todo se sembró con las acciones reales y con fechas relativas al día en que se preparó.

Se maneja desde la **sala de demostración**, `/admin/demo` («Sala de demostración» en el menú de la consola). Solo el superadmin la ve
(gate `manage-demo`); a cualquier otra persona, soporte incluido, le responde 404. Solo puede existir una empresa demo.

## 2. Antes de una sesión

- [ ] **Reiniciar demo** a lo más **2 días** antes. La sala marca la demo como vieja pasados 2 días. Lo que envejece:
  - una denuncia recibida «ayer» queda vencida a los ~2 días, y las dos en revisión (recibidas hace 20 y 14 días) pasan
    su plazo de 30 días a los 10 y 16 días;
  - las solicitudes de vacaciones pendientes se escalan: las pedidas «ayer» a los ~3 días hábiles, las de «hoy» a
    los ~4;
  - el pulso abierto cierra a los ~9 días y la evaluación NOM-035 abierta a los ~18;
  - la oferta enviada de la vacante de operadores vence a los ~7 días: después ya no se puede registrar su respuesta;
  - la asistencia de «la semana pasada» deja de serlo a la semana.
- [ ] Reiniciar también **rellena la puerta** y la **cierra**: hay que abrirla otra vez. Cada trabajador de la puerta se
  entrega una sola vez hasta el siguiente reinicio, y recibe ids nuevos en cada preparación: el enlace, la sesión y la
  llave que se llevó un público anterior dejan de servir (ver §3).
- [ ] **Revisar el buzón de denuncias.** El QR del canal no cambia entre reinicios: alguien de un público anterior puede
  seguir mandando denuncias a la demo.
- [ ] Esperar a que la sala diga **Preparada**. Mientras corre muestra **Preparando** y el paso en que va; se puede
  cerrar la página. Tarda alrededor de medio minuto (unos 25 s medidos fuera de pruebas) y unos minutos si la cola está
  ocupada; el job se corta a los 10 minutos.
- [ ] Si se rotó `APP_KEY` desde la última preparación: reiniciar (ver §6).

## 3. La sesión

1. **Entrar como dueño** o **como RH** desde la sala (impersonación; para volver, «Salir»). En la demo se puede abrir
   Compensación y Humi aunque se esté impersonando.
2. **Abrir sala (2 h)**. El QR de la puerta se muestra **una sola vez**: proyectarlo en ese momento. Abrir otra vez cierra
   la sesión anterior y su QR deja de servir: si se pierde el QR, cerrar y abrir la sala. «Cerrar sala» la cierra antes
   de las 2 h.
3. Cada persona del público escanea y recibe **un trabajador demo propio** (hay 40 reservados, repartidos en los 4
   centros). La puerta le da un enlace de un solo uso (WorkerAccess, el que RH emite, a nombre de la jefa de RH de la
   demo): pulsa «Continuar», se le pide **crear su llave de acceso** en su teléfono (huella, rostro o PIN) y entra a su
   portal personal (`/me/{slug}`). La pantalla de la llave no tiene «Ahora no»: quien quiera mirar antes, abre
   `/me/{slug}` directamente. El enlace vale 48 h o hasta el siguiente reinicio (sobrevive a la sesión de la sala:
   cerrarla no lo anula). Una cookie le devuelve el mismo trabajador si vuelve a escanear (con un enlace nuevo:
   el anterior ya se gastó o deja de servir). Cada trabajador se
   entrega **una sola vez hasta el siguiente reinicio**: no hay «liberar». Sin trabajadores libres la puerta dice
   «La sala está llena»: reiniciar. La sala muestra cuántos quedan libres.
4. Qué hace el público desde su portal. Lo delicado (confirmar la política, el puesto de pie o un documento de
   teletrabajo, el mensaje de apoyo) pide una prueba reciente: la da **con la llave que creó** al entrar. Quien no creó
   llave no puede: el código por correo nunca llega, porque el correo de la demo no sale. Es el alta real del producto,
   no un atajo de la demo: **avisar al público** antes de que escanee que se le pedirá crear una llave en su teléfono.
   La llave se queda en su teléfono a nombre de una persona ficticia y no sirve tras un reinicio: puede borrarla.
   - contestar el **pulso** abierto o la **evaluación NOM-035** abierta (el avance sube en vivo);
   - **confirmar la política** publicada (sus acuses están pendientes a propósito);
   - poner una **denuncia** en el canal de la demo (QR en la sala). El canal de la demo acepta 60 envíos por hora y 120
     al día por dirección (un salón comparte la Wi-Fi); el tope del canal, 200 al día, sigue (lo que pase de ahí se
     recibe y se retiene al día siguiente);
   - **marcar asistencia en vivo**: la demo no trae llaves ni aceptaciones del acuerdo sembradas. Cada quien marca con la
     llave que creó al entrar, acepta el acuerdo la primera vez y escanea la pantalla del checador de **su** centro: cada
     uno de los 4 centros tiene la suya (la de Oficinas Querétaro activa desde hace un mes; las otras tres, nuevas). Para
     cada persona, muestre la pantalla de SU centro: el botón «Emitir enlaces de las pantallas» de la sala emite las 4,
     cada una con el nombre de su centro; ábralas en tabletas o lado a lado en el proyector (cada pantalla dice su centro
     arriba; la persona ve el suyo en su portal, en «Avisos y resultados de su centro»). Quien escanee otra pantalla queda «fuera de su centro» (la política de la demo permite y señala): no es un
     error, y también es un buen momento para mostrar esa función. La marca también queda «fuera de zona» o «sin
     ubicación», porque el público no está en el centro: es lo que la política permite y señala. Cada enlace se muestra
     una vez y deja su pantalla sin activar hasta que se abre; una pantalla que ya muestra su código no recibe otro
     enlace (la sala solo emite los de las demás): para otro, reiniciar.
5. **Seguimiento de una denuncia:** las claves de las denuncias sembradas no se guardan; para enseñar el seguimiento,
   poner una en vivo y usar su clave.

## 4. Qué enseñar y qué evitar

- **Evitar «Por jefe» en los pulsos.** Lista grupos por jefe y cada uno enlaza a un detalle que responde 404 (bug
  conocido de Engagement, pendiente de su propio arreglo).
- **Ley Silla (Oficinas Querétaro):** cinco puntos quedan en «Falta» a propósito, para completarlos en vivo: R2
  (evaluación vigente de cada persona que trabaja de pie), R3 (acta de cada evaluación firmada), R8 (confirmación de cada
  persona evaluada: una persona de la puerta confirma en vivo con su llave), R10 (reglamento interior firmado, depositado y repartido) y
  R12 (diagnóstico y programa de seguridad y salud). R7 (medida para cada evaluación Media o Alta) queda en aviso.
- **Humi está vivo:** cada pregunta es una llamada real al modelo, cuesta y llega a PostHog como `$ai_generation`.
- **Reclutamiento:** la vacante abierta de «Operador de producción» (Planta) tiene a alguien en cada etapa, Contratado
  incluido: María José Hernández Sánchez, operadora eventual del turno 1, aceptó en carta firmada una de las dos plazas de
  planta y se contrató en su mismo puesto (un movimiento interno: la demo sigue con 180 personas). A quien está en Oferta se
  le envió hace dos días; «Chofer de reparto foráneo» quedó cerrada al cancelarse su ruta, y la requisición de «Inspector
  de calidad» que pidió la jefa de calidad espera la decisión de RH. Contratar en vivo a alguien de fuera suma una persona
  181, sin evaluaciones, marcas ni acuses.
- **Ingreso:** el expediente de María José, por su contratación de planta, está a medias: cuatro documentos aceptados, el
  comprobante de domicilio rechazado por vencido (con su nota), el acta de nacimiento por revisar (se puede aceptar o
  rechazar en vivo) y dos sin entregar; su contrato está completo y sin acuse. Es el único: Ingreso abre expediente solo a
  quien entra en los últimos 30 días (o a quien se reactiva), y a ella RH se lo abrió a mano, porque un movimiento interno
  no abre ninguno. Contratar en vivo a alguien de fuera sí abre uno, porque entra en la fecha de la oferta.
- **Acuses de la política: 77 %.** No es un error: las 40 personas de la puerta quedan pendientes.
- **Asistencia, «Teléfonos vinculados 0 de 180».** No es un error: una llave no se puede sembrar (la crea cada teléfono),
  así que la puesta en marcha queda en 3 de 4 pasos y sube con cada persona del público que crea la suya.

## 5. Lo que nunca sale

- **Correo:** ninguno. Todas las personas de la demo usan `@demo.humetria.test` y un listener cancela todo mensaje cuyos
  destinatarios son todos de ese dominio (`demo.mail_blocked`, nivel debug: no llega a PostHog con
  `LOG_POSTHOG_LEVEL=info`). Cada preparación encola y cancela más de mil avisos (el número cambia con cada historia que se suma).
- La demo no cuenta en cobros, métricas ni conteos de la consola, y los resúmenes y recordatorios programados se la
  saltan.
- Toda página de la demo lleva la marca **DEMO**.

## Para quien opera

Lo que sigue es de ingeniería: cómo corre la preparación, qué excepciones de seguridad tiene y qué revisar si algo falla.

**Cómo corre:** `PrepareDemo` o `ResetDemo` en la cola `demo` de la conexión `redis-long`, que atiende el supervisor
`supervisor-demo` de Horizon, uno a la vez. Nunca corren dos: un segundo clic responde «Ya hay una preparación corriendo».
Si la cola no acepta el job (Redis caído), la corrida falla en ese momento y la sala dice «No se pudo encolar la
preparación». Una corrida que se queda en «running» más de 30 minutos (un worker que murió) se da por abandonada y la
siguiente toma su lugar (`demo.run_abandoned`); si su job llega tarde, ya no hace nada. Un fallo queda en la sala («La
última preparación falló en …» con la clase del error) y en el log `demo.run_failed` (nivel error), solo con la clase,
nunca el mensaje. Preparar, reiniciar, abrir y cerrar la puerta y emitir el enlace del checador dejan su entrada en la
bitácora (`demo.prepare_started`, `demo.reset_started`, `demo.door_opened`, `demo.door_closed`, `demo.kiosk_reissued`),
solo con ids.

## 6. Notas de seguridad

- **Excepción a las tablas de solo inserción.** Una migración deja que 14 tablas de solo inserción (respuestas anónimas,
  tamizajes de Guía I, clima, marcas y convenios de asistencia, movimientos de vacaciones, uso, evidencia de difusión,
  evaluaciones de Ley Silla firmadas) **borren filas solo de la empresa con `is_demo`**. UPDATE y TRUNCATE siguen
  bloqueados para todas, la demo incluida. `audit_entries` no se toca: crece un poco con cada reinicio.
- **La marca `is_demo`** se pone al crear la empresa y no cambia: un trigger rechaza cambiarla en cualquier sentido, así
  que ninguna empresa real puede volverse la demo (y quedar borrable) ni la demo dejar de serlo.
- **`APP_KEY`.** Sellan con ella el código del canal de denuncias de la demo (su QR) y los enlaces de las encuestas.
  Los enlaces que reparte la puerta no dependen de ella: se guardan solo como hash y valen una vez. Al rotarla la sala muestra un QR nuevo que solo sirve tras reiniciar, y los textos cifrados viejos solo se
  leen si la llave anterior está en `APP_PREVIOUS_KEYS`. Si alguien pulsa «rotar código» en el canal de la demo, el QR de
  la sala deja de servir hasta el siguiente reinicio.
- **La puerta `demo/{code}`** es pública: el código se guarda solo como hash y se muestra una vez, tiene throttle
  por dirección (`demo-door`) y responde la misma página si el código es desconocido, está cerrado o venció. Solo entrega
  personas activas de la empresa demo.
- **Los enlaces de la puerta** son enlaces de un solo uso de WorkerAccess emitidos como la jefa de RH de la demo: valen
  48 h o hasta el siguiente reinicio, sobreviven a la sesión de la sala (`CloseDoor` no los anula) y solo se emiten dentro
  de la demo para una persona de la puerta. Cada uno deja el log `worker_access.link_created`, pero **ninguna entrada en
  la bitácora**: siendo de solo inserción, crecería con cada escaneo (aceptado). Pulsar «Continuar» es lo único que gasta
  el enlace: la vista previa de un QR no lo quema. Lo delicado pide una prueba reciente, que el visitante solo puede dar
  con una llave que cree en su propio teléfono.

## 7. Si algo falla

| Síntoma | Causa probable | Qué hacer |
|---------|----------------|-----------|
| La sala dice «Preparando» y no avanza | Horizon no corre `supervisor-demo` | Revisar Horizon; a los 30 minutos la corrida se da por abandonada y se puede volver a pulsar |
| «La última preparación falló en …» | Error en un paso (`demo.run_failed`) | Buscar en Logs `demo.run_failed` por su `run_id` y clase; volver a pulsar Reiniciar |
| «Ya hay una preparación corriendo» | Otra corrida en curso | Esperar a que termine |
| La puerta dice «La sala está llena» | Se entregaron los 40 trabajadores | Reiniciar demo y abrir la sala otra vez |
| El QR de la puerta no deja entrar | Sala cerrada, vencida (2 h) o reabierta | Abrir sala y proyectar el QR nuevo |
| El QR de denuncias da error | `APP_KEY` rotada o código rotado en la demo | Reiniciar demo |
| No se pueden emitir los enlaces del checador, o falta el de un centro | Esa pantalla ya muestra su código | Usar esa pantalla, o reiniciar demo |
| Una marca sale «fuera de su centro» | La persona escaneó la pantalla de otro centro | Nada: la marca se tomó. Que escanee la de su centro la siguiente vez |
| «Por jefe» da 404 | Bug conocido (§4) | No abrirlo en la sesión |
| Demasiadas solicitudes (429) al abrir el enlace o crear la llave | Límites de WorkerAccess por dirección: abrir el enlace 30 por minuto, crear la llave 30 por minuto, dar la prueba 60 por minuto. Un salón de ~40 personas detrás de una sola Wi-Fi los alcanza | Pedir que escaneen en tandas de ~10 o con datos móviles. La puerta permite 120 por minuto y el canal de denuncias se subió para la demo; los límites de WorkerAccess no se subieron (son los de seguridad del producto): subirlos es decisión del dueño |
| Pide una prueba o no puede confirmar | El visitante aún no tiene llave | Que cree su llave en su teléfono (§3) |

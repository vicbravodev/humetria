# Auditoría: flujos operativos diarios (persona trabajadora y RH)

Alcance: Attendance, Leave, Onboarding, Organization, WorkerAccess, Notifications, Messaging, scheduler/jobs.
Método: lectura de código (solo lectura, sin correr tests). Rutas relativas a `app/Modules/` salvo que se indique.
**CONFIRMADO** = tracé el camino completo en el código. **PLAUSIBLE** = la mecánica está en el código, pero el disparador depende de algo externo o de una decisión de producto que no pude verificar.

No encontré ningún hallazgo Crítico (fuga entre empresas, pérdida de datos o ruptura de anonimato) en esta área. Hay 3 Altos que un primer cliente va a tocar en su primera semana.

---

## Crítico

Ninguno.

---

## Alto

### A1. Una salida olvidada bloquea la entrada del día siguiente (y lo natural es «arreglarlo» con una jornada de 23 horas)

- **Dónde:** `Attendance/Actions/RecordMark.php:72-87` (`ensureFollows` lee la última marca efectiva de toda la historia, sin límite de tiempo), `Attendance/Enums/MarkType.php:25` (`Start` solo después de `null` o `End`), `resources/js/lib/attendance/punch.ts:217` («Ya marcó su entrada.»), `Attendance/Actions/CloseDays.php:87` (el día se cierra dos días después).
- **Escenario:** Ana marca entrada el lunes 09:00 y olvida la salida. El martes 08:55 la pantalla de Marcar solo le ofrece «Descanso» y «Salida» (`PunchDay::of` → `allowedAfter(Start)`). Si toca «Entrada», el servidor responde `day_already_open`. Sus opciones:
  1. Tocar «Salida» el martes 08:55 y luego «Entrada»: el lunes queda con ~24 h trabajadas, horas triples y banderas `DayOver12Hours` en el reporte de autoridad, hasta que RH corrija.
  2. Pedir una corrección (salida olvidada): sigue sin poder marcar entrada hasta que RH la apruebe, así que el martes también queda sin entrada y necesita una segunda corrección.
- **Agravante:** el aviso «le faltó la salida» (`WarnMissingExit`) sale al cerrar el día, que es anteayer (`subDays(2)`), es decir, llega el miércoles en la mañana, cuando el bloqueo ya ocurrió el martes.
- **Impacto:** olvidar la salida es el error más común de un checador. Con 100 personas pasa a diario: o RH aprueba correcciones en cadena, o el registro de jornada se llena de días de 20+ horas y horas extra falsas (el documento que se presenta a la STPS).
- **Arreglo sugerido:** permitir `Start` cuando la jornada abierta empezó hace más de N horas (p. ej. 16-20 h, configurable), dejando el día anterior como «sin salida» para corrección; el aviso de salida faltante al intentar marcar, no dos días después.
- **Estado:** CONFIRMADO (el test `RecordMarkTest` «a second start in a row» fija el rechazo, sin condición de tiempo). Es comportamiento documentado («Día abierto»), pero el efecto operativo no está resuelto.

### A2. Invitación masiva al portal: un fallo de correo deja a la persona sin invitar, RH ve «enviadas» y el reenvío masivo la salta 48 h

- **Dónde:** `WorkerAccess/Jobs/SendWorkerInvitation.php:22-67` (sin `$tries`; `config/horizon.php:210` da 1 intento), `WorkerAccess/Actions/IssueAccessLink.php:53-70` (crea y confirma el enlace, luego manda el correo en línea), `WorkerAccess/Actions/InviteCenter.php` (cuenta `with_link` y no reenvía), `Messaging/Support/ResendApiTransport.php:54` (cualquier respuesta no 2xx lanza excepción; no hay reintento ni límite de ritmo para correo), `config/horizon.php:246` (10 procesos en producción).
- **Escenario:** RH invita a un centro de 300 personas. Se encolan 300 jobs; 10 workers mandan correo a Resend en paralelo. Si Resend responde 429 (su límite por segundo es bajo) o hay un hipo de red, el job falla en su único intento. El enlace ya quedó guardado y abierto, así que:
  - la persona nunca recibió nada;
  - RH vio «300 enviadas» (el conteo se calcula antes de encolar);
  - si RH repite «invitar centro», esas personas caen en `with_link` y se saltan durante las 48 h de vigencia del enlace.
  Solo queda el log `worker_access.invitation_email_failed` y el job en `failed_jobs`.
- **Impacto:** el día del arranque del primer cliente, una fracción de la plantilla no puede entrar ni marcar y RH no tiene en pantalla quiénes son.
- **Arreglo sugerido:** `tries=3` con `backoff` en el job, reusando el enlace ya emitido (como hace `FallBackToMail` con `tokenFor`), y un `RateLimited` para el correo masivo; o revocar el enlace cuando el correo falla.
- **Estado:** mecánica CONFIRMADA; que Resend devuelva 429 con 10 workers es PLAUSIBLE (no lo medí).

### A3. La importación «actualiza» a personas dadas de baja sin reactivarlas ni avisar

- **Dónde:** `Organization/Actions/PlanEmployeeImport.php:151-160` (carga todos los empleados, inactivos incluidos, en `byNumber`/`byEmail`), `:199` y `:261` (el match no mira `active`), `:340-349` (`warningsOf` solo avisa de grupo/categoría), `Organization/Actions/ImportEmployees.php` (rama `existingId !== null`: `update($attributes)` sin tocar `deactivated_at`, y no reserva asiento).
- **Escenario:** RH dio de baja a Luis (o lo hizo por error) y semanas después sube la plantilla completa donde Luis vuelve a aparecer. La vista previa lo muestra como «actualizado». Tras importar, Luis sigue inactivo: no aparece en listas de activos, no recibe invitaciones, no puede marcar y su enlace no abre (`OpenAccessLink` exige `active`). Nada en pantalla dice por qué.
- **Efecto secundario:** si el archivo le cambia el centro, se emite `EmployeeMoved` para una persona inactiva.
- **Impacto:** el primer cliente va a cargar y recargar su plantilla por archivo; un recontratado queda fantasma y RH cree que ya está dado de alta.
- **Arreglo sugerido:** en el plan, marcar la fila de una persona inactiva como error o advertencia explícita («está dada de baja: reactívala desde su ficha») o reactivarla dentro de la importación con `ReactivateEmployee` (que sí reserva asiento).
- **Estado:** CONFIRMADO en el plan y la acción; no revisé si `ImportChanges::between` pinta algún indicio del estado (no parece: compara campos del archivo).

---

## Medio

### M1. Vacaciones adelantadas: la deuda no se descuenta al aprobar, así que se aprueba por encima del saldo sin que la política lo permita

- **Dónde:** `Leave/Actions/DecideRequest.php:98-100` (`Approval::assess($periods, …)` y `covered()` solo miran los periodos), `Leave/Support/Balances.php` (`available()` sí resta los adelantos, que son asientos sin periodo).
- **Escenario:** a Marta le adelantaron 5 días (asiento sin periodo, −5). Llega su aniversario: se le otorgan 12. Su saldo visible es 7. Pide 12 días: `had_balance` sale `false` (informativo), pero al aprobar el periodo tiene 12 → `covered()` es verdadero → se aprueba sin revisar `allowsAdvance`, sin `authorized_by` y sin bitácora de adelanto. Saldo final −5.
- **Impacto:** contradice el criterio C-17 («solo se aprueba si su política permite adelantar… con el nombre de quien los autorizó»). El adelanto nunca se cobra: se arrastra indefinidamente.
- **Arreglo sugerido:** en `charge()`, cubrir primero la deuda (restar `Balances::advanced` de lo disponible antes de decidir `covered`), o saldar el adelanto contra el periodo nuevo en `GrantEntitlement`.
- **Estado:** CONFIRMADO.

### M2. Doble devolución de días: solicitud recortada por una baja y luego cancelada por RH

- **Dónde:** `Leave/Actions/TrimRequestsAfter.php` (`giveBack`: asientos `Adjustment` +N ligados a la solicitud, que sigue `Approved`/`Taken`), `Leave/Actions/CancelRequest.php:61-67` (devuelve el total de cada asiento `Taken` de la solicitud, sin restar ajustes previos).
- **Escenario:** vacaciones aprobadas de 10 días; la persona se da de baja al día 4 → el recorte devuelve 6 y deja la solicitud en 4 días. Después RH la cancela (RH puede cancelar cualquier solicitud viva): se devuelven otros 10. El periodo queda con 6 días de más.
- **Impacto:** infla `pending_days` del finiquito (`SettleTermination` liquida lo que haya hoy) o el saldo de alguien que regresa.
- **Arreglo sugerido:** en `CancelRequest`, devolver la suma neta de los asientos de la solicitud (`Taken` + `Adjustment`), no solo los `Taken`.
- **Estado:** CONFIRMADO por lectura (no lo ejecuté).

### M3. Corregir la fecha de ingreso no recalcula los periodos ya otorgados

- **Dónde:** `Leave/Actions/GrantEntitlements.php` (`grantFor`/`grantIn` solo otorgan años que faltan, por `years_of_service`), `Organization/Events/` (no hay evento de cambio de fecha de ingreso; ningún listener en Leave).
- **Escenario:** la plantilla se importa con 2020 donde era 2022. Esa noche (o al crear a la persona) se otorga el periodo del año 6 con sus días. RH corrige la fecha: el periodo del año 6 se queda con su saldo y sus fechas; los aniversarios futuros se recorren.
- **Impacto:** saldos de vacaciones mal en la primera carga, que es justo cuando hay más errores de captura; solo se arregla a mano con ajustes.
- **Arreglo sugerido:** al cambiar `hired_on` o la antigüedad reconocida, anular los periodos de origen `anniversary` que ya no corresponden (como `VoidLaterPeriods`) y volver a otorgar; o al menos avisar a RH.
- **Estado:** CONFIRMADO por ausencia (no existe el evento ni el listener).

### M4. Reingreso: se otorgan periodos completos de aniversarios que cayeron mientras la persona no trabajaba aquí

- **Dónde:** `Leave/Listeners/GrantOnHire.php` → `GrantEntitlements::grantFor` (todo aniversario desde `tracking_since` hasta hoy que no exista), `Leave/Listeners/VoidTerminationOnReactivation.php:31` (restaura lo que anuló la baja), `Organization/Actions/ReactivateEmployee.php` (conserva la fecha de ingreso original).
- **Escenario:** baja en enero, reingreso en noviembre, aniversario en junio. Al reactivar se le otorga (o restaura) el periodo de junio completo.
- **Impacto:** para deshacer una baja por error es lo correcto; para una recontratación real regala un año de vacaciones no devengado, salvo que RH cambie la fecha de ingreso antes (y entonces cae en M3).
- **Arreglo sugerido:** al reactivar, preguntar «deshacer baja» o «recontratación con nueva fecha de ingreso» y otorgar según la respuesta.
- **Estado:** PLAUSIBLE (el código lo hace; puede ser decisión de producto: el README de Onboarding dice que el reingreso conserva la primera fecha).

### M5. Personas sin correo: no hay invitación masiva ni recuperación de acceso, aunque tengan WhatsApp

- **Dónde:** `WorkerAccess/Actions/IssueAccessLink.php:53,64` (sin correo → devuelve la URL a RH y no intenta WhatsApp), `WorkerAccess/Actions/InviteCenter.php` (`without_email` se cuenta y se salta), `WorkerAccess/Actions/RequestAccessLink.php:23` (pedir enlace solo por correo), `WorkerAccess/Jobs/SendWorkerInvitation.php` (sale si `email === null`).
- **Escenario:** planta con operadores sin correo pero con celular. RH tiene que emitir y entregar a mano un enlace por persona (vigencia 48 h). Si alguien cambia de teléfono, no puede pedir enlace solo: otra vez RH.
- **Impacto:** fricción fuerte de arranque para un cliente con personal operativo; los avisos del portal sí salen por WhatsApp, la invitación no.
- **Arreglo sugerido:** que `IssueAccessLink` use el canal WhatsApp cuando hay celular y plantilla aprobada aunque no haya correo.
- **Estado:** CONFIRMADO (hueco funcional, documentado como diseño).

### M6. Marcas sin conexión del último día se rechazan si la baja se captura antes de que el teléfono entregue

- **Dónde:** `Attendance/Actions/RecordOfflineMark.php:146` (`! person->active → PersonInactive`, con el estado de hoy), frente a la línea de la firma, que sí acepta llaves revocadas si `declaredAt <= revokedAt`.
- **Escenario:** la persona marca su salida sin señal a las 18:00; RH captura la baja a las 18:30; el teléfono entrega a las 19:00 → rechazada. Su último día queda sin salida y ya no puede pedir corrección (portal cerrado); RH tiene que agregarla a mano.
- **Impacto:** jornada incompleta justo en el día que más se disputa (finiquito).
- **Arreglo sugerido:** aceptar la marca si `declaredAt` es anterior a `deactivated_at` (el contrato `Roster` tendría que exponerlo), como ya se hace con la llave revocada.
- **Estado:** CONFIRMADO.

---

## Bajo

### B1. Anular una marca no valida la secuencia del día
- **Dónde:** `Attendance/Actions/CorrectMarkDirectly.php:60` y `Attendance/Actions/ReviewOfflineMark.php:142` (`$at !== null && ! CorrectedSequence::follows(...)`: con `$at === null` no se revisa).
- **Escenario:** RH anula la entrada de un día que tiene descanso y salida → queda una salida huérfana; o anula una salida → dos entradas seguidas y el día anterior «sin salida».
- **Impacto:** días raros en reportes; hacia adelante no rompe el marcado.
- **Arreglo:** validar la secuencia resultante también al anular, o advertir en la vista previa.
- **Estado:** CONFIRMADO.

### B2. El cierre nocturno se reclama antes de encolarse
- **Dónde:** `Attendance/Actions/DispatchCloseDays.php:52-53` (`LocalRuns::claim` y luego `dispatch`).
- **Escenario:** Redis falla entre las dos líneas, o el job agota sus 3 intentos: ese centro no cierra ese día local y nadie lo reintenta. La semana se recupera la noche siguiente; los avisos de salida faltante de ese día, no.
- **Arreglo:** encolar dentro de una transacción con el reclamo, o liberar el reclamo si `dispatch` lanza.
- **Estado:** CONFIRMADO (impacto pequeño).

### B3. Reintento de avisos del portal puede duplicar el WhatsApp
- **Dónde:** `Attendance/Jobs/SendMissingExit.php:55` (y los demás jobs que llaman `PortalNotices::send` con `tries=3`), `WorkerAccess/Support/PortalNoticeSender.php` (crea `SentNotice`, reserva cuota y encola WhatsApp; luego el job manda correo).
- **Escenario:** el WhatsApp se encola, el correo siguiente falla, el job reintenta: segundo WhatsApp y segunda reserva de cuota.
- **Arreglo:** hacer idempotente `send` por (`template`, `subject_id`).
- **Estado:** PLAUSIBLE (solo aplica con `whatsapp.templates.portal_notices` encendido).

### B4. Invitación por WhatsApp que falla tarde no tiene respaldo
- **Dónde:** `WorkerAccess/Listeners/FallBackToMail.php:45-50` (si el enlace ya venció: `fallback_unavailable`), `Messaging/Jobs/SendWhatsAppMessage.php` (`retryUntil` 3 días; tope diario libera al día siguiente), `Messaging/Actions/ReconcileUnknown.php:36` (un `unknown` termina fallido sin correo).
- **Escenario:** el WhatsApp de invitación queda en espera por tope diario o en `unknown`; cuando por fin falla, el enlace de 48 h ya venció o la regla 8 no manda correo. La persona nunca recibe nada y RH no lo ve en la lista de accesos.
- **Arreglo:** al fallar sin respaldo, marcar a la persona como «invitación no entregada» en Accesos.
- **Estado:** PLAUSIBLE.

### B5. El finiquito de vacaciones no salda los días adelantados
- **Dónde:** `Leave/Actions/SettleTermination.php:55` (recorre solo periodos; los asientos sin periodo quedan).
- **Escenario:** persona con −5 adelantados se liquida y luego regresa: arranca con −5 para siempre.
- **Estado:** CONFIRMADO (borde raro).

### B6. Solicitudes sin responder cuyas fechas ya pasaron se quedan «en espera»
- **Dónde:** `Leave/Actions/RouteRequests.php` (`markTaken` solo toca `Approved`; nada cierra una `Requested` vencida).
- **Escenario:** nadie responde; la solicitud sigue viva, cuenta en «en espera» y bloquea por traslape nuevas solicitudes en esas fechas.
- **Estado:** CONFIRMADO (RH la puede rechazar a mano).

### B7. El QR de una marca sin conexión se verifica solo con la `APP_KEY` actual
- **Dónde:** `Attendance/Support/QrToken.php` (`sign` usa `app.key`; el boleto sí acepta `APP_PREVIOUS_KEYS`).
- **Escenario:** se rota la llave con marcas en cola: se aceptan, pero pierden la base `QrWindow` y quedan como hora declarada.
- **Estado:** CONFIRMADO (solo afecta al rotar la llave).

---

## Lo que revisé y está bien

- **Marcado en línea:** candado por persona (`MarkLock`) antes de validar la secuencia; dos toques simultáneos no pasan ambos. La hora la pone el servidor.
- **Persona dada de baja:** no puede marcar (`RecordMark`, `MarkController` 404), ni abrir enlace, ni pedir boletos; se revocan llaves, llaves de dispositivo, enlaces y sesiones dentro de la transacción de la baja. Todos los jobs de aviso que leí (`SendMissingExit`, `SendWorkerInvitation`, `SendRequestedLink`, `PortalNoticeSender`, `FallBackToMail`) revisan `active` al ejecutarse.
- **Marcas sin conexión:** boleto de un solo uso (nonce único con índice, repetición idempotente por hash, conflicto si cambia el contenido), entregas concurrentes serializadas, hora acotada entre boleto y recepción y entre marcas vecinas, copia de una marca en línea detectada (`alreadyRecorded`).
- **Turnos nocturnos:** el día pertenece a la fecha local de su entrada; el cierre espera un día completo; la semana se lee por ventanas por persona; la zona de cada marca se guarda en la marca.
- **Cierre nocturno:** una vez por centro y día local (`local_runs`), idempotente; aviso de salida faltante una sola vez (`MissingExitNotice` con `createOrFirst`); semana abierta una sola vez.
- **Confirmación de semana:** candado de marcas antes de la fila, huella de lo leído, reapertura por corrección, marca sin conexión o ausencia dentro de la misma transacción.
- **Correcciones:** una marca se corrige una vez, el original no se toca, la secuencia se valida al mover o agregar, bitácora con ids.
- **Vacaciones:** traslapes bajo candado por persona, aprobación única (`lockForUpdate` + estado), cancelación con asientos inversos al mismo periodo y tramo, otorgamiento idempotente por año de servicio, baja que cancela/recorta/anula y reactivación que restaura sin duplicar.
- **Líneas de reporte:** ciclo impedido por trigger en la base y `CHECK` de no ser su propio jefe; la importación suelta primero a quienes intercambian lugar; la baja reasigna a los reportes directos.
- **Onboarding:** un expediente abierto por persona (índice único + carrera resuelta), acuse sobre el SHA-256 del texto exacto leído y bajo candado, cambio de RH que deja el acuse desactualizado, documento aceptado que no se reemplaza, baja que cancela el expediente.
- **WorkerAccess:** enlace gastado con un `UPDATE` condicional, token solo en la dirección (nunca en cola ni log), enlaces anteriores revocados al emitir, sesión con tope de inactividad y absoluto y `valid_after`, código de prueba con intentos contados antes de comparar.
- **Messaging:** webhooks idempotentes por id de evento en la misma transacción que su efecto, estados que no retroceden, huérfanos reprocesados, STOP/ALTA una sola vez, mensaje marcado `unknown` antes de llamar a Meta para no enviar dos veces, pausa y topes diario/plataforma.
- **Push:** suscripción por `upsert`, teléfono caducado olvidado, 429 respetando `Retry-After`, 403 sin borrar suscripciones, se olvidan al revocar el acceso.

## Lo que no revisé

- `Attendance/Actions/BuildAuthorityReport.php` (543 líneas) y las páginas de reportes: solo los puntos que tocan los hallazgos.
- Kiosco/pantalla QR (`KioskDevice`, rutas `/a/{slug}`), geocerca (`Geofence`) y guardado de horarios (`SaveSchedule`, `ScheduleStartLocked`).
- El cliente PWA (orden de entrega de la cola sin conexión, service worker): solo leí el lado servidor.
- Firmas de webhooks y throttles (área de seguridad).
- No ejecuté ningún test; los hallazgos CONFIRMADOS lo son por lectura del código.

# Auditoría de módulos: Complaints, Recruitment, Disclosure, Interventions, Telework, Announcements, FirstSteps, Demos

Solo lectura. No se corrió ningún test: todo lo marcado CONFIRMADO está trazado en código (archivo:línea), no ejecutado.
Rutas relativas a la raíz del worktree.

## Crítico

Ninguno. No encontré anonimato roto, fuga entre empresas ni fuga de la demo a una empresa real.

## Alto

### A1. Un gestor que pierde el permiso de atender quejas deja sus casos huérfanos y nadie se entera

- **Dónde:** `app/Modules/Complaints/Listeners/EndAssignmentsOnRoleConflict.php:25-44`,
  `app/Modules/Complaints/Support/UnassignedCases.php:19`, `app/Modules/Complaints/Actions/RouteUnassignedComplaints.php:31`,
  `app/Modules/Complaints/Support/HeldCase.php:21`, `app/Modules/Complaints/Actions/SendComplaintDigests.php` (`sweep`, solo `active->all()`).
- **Escenario:** Ana (rol `hr`) es la única asignada a una queja. El dueño la cambia a `viewer` (o le quita
  `handle-complaints`). El listener de cambio de rol solo termina asignaciones cuando hay conflicto C-45 (`excludes`); aquí
  no lo hay, así que la asignación queda con `ended_on = null`. Ana recibe 403 (`HeldCase`). El caso no cuenta como «sin
  asignar» (ambas consultas excluyen todo caso con una asignación abierta), «Reasignar» no lo toca, y el resumen por correo
  y los recordatorios de plazo solo salen a gestores activos. El denunciante sigue viendo «1 persona atiende su caso».
- **Impacto:** una queja de violencia laboral queda sin atender indefinidamente y sin ninguna señal en el panel. Solo se
  cubre el retiro total de la empresa (`MemberRemoved`), no el cambio de rol, que es lo más común.
- **Arreglo:** en `EndAssignmentsOnRoleConflict::handle`, si la persona ya no tiene `handle-complaints`, terminar todas sus
  asignaciones con `EndedAssignments::of(..., 'role_lost')` (o que «sin asignar» cuente solo asignaciones de `ActiveHandlers`).
- **CONFIRMADO** (trazado; en `tests/Feature/Complaints` no hay prueba de un gestor que cambia de rol con casos asignados, solo el 403 del viewer).

### A2. El aviso de privacidad de Reclutamiento promete derechos que la plataforma no permite ejercer ni atender

- **Dónde:** `app/Modules/Recruitment/Support/RecruitmentDefaults.php:157` (aviso por omisión),
  `docs/normas/reclutamiento/criterios.md:150-153` (C-09), `app/Modules/Recruitment/Actions/FileDataRequest.php:25`,
  `routes/recruitment-public.php:58-60`.
- **Escenario:** el aviso dice que el candidato puede «rectificarlos, cancelarlos u oponerse a su uso, y revocar su
  consentimiento, desde el enlace personal». El enlace solo ofrece: copia de datos (Acceso), oponerse a la IA y renovar la
  bolsa de talento. `DataRequestType` tiene `rectification`, `cancellation` y `opposition`, pero ningún código los crea
  (único uso: `FileDataRequest` con `Access`). Además:
  - No hay acción para revocar el consentimiento de bolsa de talento (`'revoked_at' =>` solo se escribe en `OpposeAi` y
    `MergeCandidates`): quien marcó la casilla queda hasta `talent_pool_months` (6 a 60) aunque retire su postulación.
  - RH no puede borrar ni bloquear a un candidato a petición: `blocked_at` solo lo pone el reloj de retención
    (`Jobs/BlockExpiredCandidates.php:24`). Tampoco hay edición de datos del candidato (rectificación).
- **Impacto:** el primer candidato que pida por correo «borren mis datos» deja a la empresa sin forma de cumplir dentro de
  los 20 días (LFPDPPP), y el aviso publicado en su página de empleos afirma lo contrario. El aviso menciona también
  «escribiendo a {contacto}», lo que da una vía, pero RH no tiene con qué ejecutarla ni dónde registrarla.
- **Arreglo:** botón «Revocar bolsa de talento» y «Pedir cancelación» en el enlace (crea `DataRequest` del tipo), y una
  acción de RH «Cancelar datos» que ponga `blocked_at = now()`; o, como mínimo hoy, ajustar el texto del aviso y C-09.
- **CONFIRMADO.**

## Medio

### M1. El formulario de queja caduca a las 2 horas y recargar borra todo lo escrito

- **Dónde:** `config/complaints.php:49` (`max_seconds => 7200`), `app/Modules/Complaints/Support/TicketSigner.php:32`,
  `resources/js/hooks/use-complaint-form.ts:21-54` (el `ticket` es la prop de la carga inicial; nunca se renueva).
- **Escenario:** alguien abre el QR, redacta con calma (o deja la pestaña y vuelve tras la comida) y envía pasadas 2 h. El
  servidor responde «La página se abrió hace demasiado… Recargue la página». Por diseño nada se guarda en el navegador, así
  que recargar pierde la descripción (hasta 5,000 caracteres) de un hecho que costó escribir.
- **Impacto:** el denunciante pierde su queja en el momento más frágil; es probable que no la reescriba.
- **Arreglo:** que el formulario pida un ticket nuevo antes de enviar (GET ligero) o subir `max_seconds` a 24 h como
  Reclutamiento (`config/recruitment.php:48`).
- **CONFIRMADO** (servidor y cliente leídos; no probado en navegador).

### M2. Quien vuelve a postularse queda partido en dos candidatos y «pedir nuevo enlace» abre el equivocado

- **Dónde:** `app/Modules/Recruitment/Actions/Apply.php:133-140`,
  `app/Modules/Recruitment/Http/Controllers/Public/CandidateStatusController.php:110-114`.
- **Escenario:** María se postuló en marzo; en junio se postula a otra vacante con el mismo correo. `Apply` crea un segundo
  candidato (`possible_duplicate = true`) hasta que RH los una a mano. Su oferta de junio vive en el duplicado. El enlace
  del correo sirve una vez y la cookie dura una hora; cuando pide «nuevo enlace», `requestLink` ordena por
  `possible_duplicate` y le manda el del candidato original: ve solo la postulación de marzo, sin la oferta que debe aceptar.
  Lo mismo con «copia de mis datos»: sale solo la mitad.
- **Impacto:** candidatos recurrentes no pueden aceptar su oferta ni ver su proceso si RH no unió las fichas; RH tendría que
  registrar la respuesta a mano.
- **Arreglo:** en `requestLink`, mandar el enlace del candidato con una postulación activa más reciente (o un enlace por cada
  candidato no bloqueado de ese correo).
- **CONFIRMADO.**

### M3. Volver a postularse a la misma vacante responde «recibido» y no guarda nada

- **Dónde:** `app/Modules/Recruitment/Actions/Apply.php:174-179` (`earlier`) y su uso al inicio de `handle`.
- **Escenario:** (a) la persona se equivocó de CV y se postula de nuevo con el correcto: se descarta en silencio y RH ve el
  CV viejo; (b) retiró su postulación y se arrepiente; (c) fue bloqueada por retención y la vacante sigue abierta.
  `earlier` no mira `disposition` ni `blocked_at`. En los tres casos la pantalla dice «recibimos tu postulación» y no llega
  correo.
- **Impacto:** candidatos que creen estar en el proceso y no lo están, o con el CV equivocado.
- **Arreglo:** que `earlier` solo cuente postulaciones activas de candidatos no bloqueados, y que una repetida guarde el CV
  nuevo como versión.
- **CONFIRMADO** (el silencio es deliberado para no revelar correos; el efecto de los tres casos no parece considerado).

### M4. Un caso cerrado puede cerrarse otra vez: se pisa «Retirado por la persona» y se reinicia la retención

- **Dónde:** `app/Modules/Complaints/Actions/CloseCase.php:27-45` (sin guarda de estado),
  `app/Modules/Complaints/Http/Requests/CloseCaseRequest.php:31-32`, `app/Modules/Complaints/Actions/WriteToReporter.php:20`.
- **Escenario:** el gestor tiene el caso abierto en pantalla; mientras, la persona lo retira. El gestor pulsa «Cerrar» con
  «Sin elementos»: la resolución `withdrawn` se reemplaza y `closed_on` pasa a hoy. Cualquier POST repetido a `/close` sobre un
  caso cerrado mueve `closed_on`, y la purga (`PurgeComplaints`, que cuenta desde `closed_on`) nunca llega. `WriteToReporter`
  también escribe en casos cerrados, donde la persona ya no puede contestar.
- **Impacto:** estadística de resoluciones falseada y datos que sobreviven a su retención.
- **Arreglo:** `if ($complaint->status === ComplaintStatus::Closed) return;` en `CloseCase` y validación equivalente en `WriteToReporter`.
- **CONFIRMADO.**

### M5. Lista de verificación de teletrabajo con muchas fotos puede rebasar el límite de subida

- **Dónde:** `config/telework.php:9-20` (8 MB por foto, hasta 40 por lista = 320 MB),
  `app/Modules/Telework/Http/Controllers/PortalChecklistController.php:63`, `Dockerfile` (no fija `PHP_POST_MAX_SIZE` ni
  `PHP_UPLOAD_MAX_FILE_SIZE`; solo `PHP_MEMORY_LIMIT=512M`).
- **Escenario:** una persona adjunta 25 fotos de celular de 4 a 6 MB en un solo envío. El cuerpo supera el tope de la imagen
  base (y el de Cloudflare, si el dominio pasa por su proxy); la respuesta es un 413 sin manejo y pierde sus respuestas. No
  hay compresión en el cliente ni manejo de `PostTooLargeException`.
- **Impacto:** teletrabajadores que no logran enviar su lista desde el celular.
- **Arreglo:** fijar los límites en el Dockerfile según `docs/superpowers/specs/2026-10-30-nom-037-design.md:434-438`, o
  bajar `max_photos_per_checklist` a lo que quepa.
- **PLAUSIBLE** (no verifiqué los valores por omisión de la imagen `serversideup/php` ni el proxy de producción).

## Bajo

- **B1. Rotar el código del canal deja sin seguimiento a quienes ya denunciaron.**
  `app/Modules/Complaints/Actions/RotateAccessCode.php:21`. El folio y la clave siguen válidos, pero el enlace guardado
  (`/c/{código viejo}/follow-up`) da 404 y nada les dice dónde está el nuevo. Es deliberado («every link given out before
  stop working»); conviene advertirlo en la confirmación de «Rotar». CONFIRMADO, riesgo de diseño.
- **B2. Conflicto de interés solo por rol, no por persona.** `app/Modules/Complaints/Enums/RespondentKind.php` (`excludes`).
  Una queja contra «mi jefe inmediato» o «un compañero» se entrega a todos los gestores aunque el denunciado sea uno de
  ellos (solo se excluye RH y dirección). Depende de que el gestor se excuse. Diseño documentado (C-45); vale decírselo al
  cliente al designar gestores. CONFIRMADO, riesgo de diseño.
- **B3. Queja retenida por el tope diario nunca recibe su correo de confirmación.**
  `app/Modules/Complaints/Actions/SubmitComplaint.php` (rama `if ($held)`), `ReleaseHeldComplaints` no llama a
  `ReporterNotifier::received`. Solo afecta pasado el tope de 200 al día. CONFIRMADO.
- **B4. Fotos de la lista de teletrabajo quedan huérfanas si el envío falla después de guardarlas.**
  `PortalChecklistController.php:63`: `storeMany` corre antes de `SubmitChecklist::handle`; si este lanza validación, los
  archivos quedan en disco y cuentan contra la cuota. PLAUSIBLE (no leí `SubmitChecklist`).
- **B5. Un PDF hostil puede tumbar al worker que extrae el texto del CV.**
  `app/Modules/Recruitment/Support/CvText.php:43`: `parseContent` de hasta 10 MB sin límite de memoria ni `timeout` en
  `ExtractFileText`; un error fatal no lo atrapa el `catch (Throwable)` y el archivo queda en `pending`. PLAUSIBLE.
- **B6. Los prospectos de demo no tienen retención.** `app/Modules/Demos/Actions/ForgetAdClicks.php` borra solo el click id
  a los 90 días; nombre, correo y teléfono de `demo_requests` descartadas se quedan para siempre. CONFIRMADO; revisar contra
  el aviso de privacidad de la landing.

## Lo que revisé y está bien

- **Anonimato de denuncias:** sin sesión, cookie, IP, navegador ni hora (solo el día); UUID v4; textos cifrados; el log de
  recepción no lleva id de caso; la asignación automática no se audita; el resumen a gestores es por hora y solo conteos.
- **Seguimiento con folio y clave:** la clave se guarda como hash, misma respuesta y mismo trabajo para folio inexistente o
  clave mala, dentro de la empresa del canal, con límite por dirección.
- **Complaints no tiene adjuntos:** no hay subida de archivos en el módulo; no aplica el riesgo de metadatos.
- **Correo «solo escritura» del denunciante:** cifrado, ninguna pantalla lo lee, se borra 30 días tras el cierre y en la purga;
  sale con `notifyNow` (no queda en la cola).
- **Acceso a casos:** solo por asignación vigente, 404 para lo ajeno, y el conflicto C-45 se revalida en cada lectura.
- **Purga de denuncias:** borra hilo, asignaciones, folio y clave; respeta la retención legal; corre aunque la empresa esté suspendida.
- **Demo → empresa real:** el reinicio borra por `tenant_id` de la única empresa `is_demo` (fijo desde el alta) y sus
  carpetas `{tipo}/{empresa}`; convertir una solicitud crea una empresa vacía, no copia nada. La puerta y la guía solo
  operan dentro de la demo.
- **Enlace del candidato:** token de 32 bytes guardado como hash, un solo uso, cookie firmada de una hora ligada a la
  empresa; ofertas y retiros solo sobre postulaciones propias; candidatos bloqueados no entran.
- **Postulación con correo ajeno:** nunca escribe sobre un candidato existente; el enlace sale al correo, no a quien llenó el formulario.
- **CVs:** tipo decidido por contenido (PDF o DOCX), 10 MB, disco privado, cuota; el DOCX no se descomprime más allá de 5 MB.
- **IA en Reclutamiento:** no corre si la persona se opuso o no recibió el aviso; el CV se limpia antes y nunca se manda sin limpiar.
- **Retención de candidatos:** bloqueo y borrado diarios con archivos; el contratado se conserva mientras trabaja.
- **Slugs de vacante:** `seguimiento` está reservado (`CreateVacancy.php:62`); `mis-datos` no choca porque su ruta lleva un segmento más.
- **Página de trabajadores (Disclosure):** solo centros y lo publicado; resultados con el mínimo aplicado; enlace revocable.
- **Acuses de política:** a quien entra después de publicar también se le pide (`RequestPolicyFromNewStaff`).
- **Portal de teletrabajo:** cada lista, foto, visita, documento y equipo se busca dentro de lo propio de la persona.
- **Interventions:** acción y avance se buscan dentro del Programa de la campaña de la URL; transiciones de estado validadas.
- **Modo mantenimiento:** vive en caché pero `announcements:refresh` lo relee cada minuto (`routes/console.php:347`).
- **FirstSteps:** leído completo; solo el dueño, nada individual, no escribe al suplantar.

## No revisado (no lo doy por bueno)

- Recruitment: requisiciones, entrevistas (zonas horarias, ICS), redacción y aprobación de ofertas, métricas, paquete de
  evidencia, enlace de descarga de datos (`DataDownloadLinks`), portal interno de vacantes.
- Telework: comité, visitas, capacitación, certificados, dossier, avisos escritos, revisiones programadas (panel de RH).
- Disclosure: redacción con preguntas, matriz y tablero, dossier, registros de difusión con evidencia.
- Interventions: `SaveAction`, `CreateProgram`, resúmenes por correo.
- Demos: formulario público de solicitud y atribución de anuncios (`RememberDemoAttribution`), consola de solicitudes.
- Tenancy (alta de empresa, invitación del dueño): leído de paso, sin auditar; `CreateTenant` crea solo la fila y cada
  módulo siembra sus valores al abrirse por primera vez.
- Datos reales (acentos, nombres largos): solo revisé validaciones (150 caracteres en nombres, limpieza de nombre con
  acentos para la IA); no probé nada en navegador.

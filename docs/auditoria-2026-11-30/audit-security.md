# Auditoría de seguridad: aislamiento multi-tenant, autorización y superficie pública

Fecha: 2026-11-30. Rama `claude/fable-project-audit-7b67af` (main en `4bd93da61`). Solo lectura: no se editó nada ni se corrieron tests.

**Veredicto:** no encontré ningún hueco Crítico ni fuga entre empresas. El aislamiento falla cerrado (el scope lanza sin empresa, una ruta sin permiso en el mapa da 403, las listas de excepciones están fijadas por tests). Los huecos reales están en el **ciclo de vida de la llave y la sesión de la persona trabajadora** y en **cómo ve la app la IP del cliente en producción**.

Cómo se hizo: tracé yo mismo Tenancy (resolución, miembros, roles, permisos por ruta, empresa suspendida/solo lectura), impersonación y SSO; tres subagentes barrieron (a) los 62 `withoutGlobalScope`, el SQL crudo, las reglas de validación y los jobs/comandos, (b) el portal `/me/{slug}` y el checador, (c) las rutas públicas, archivos, CSP, sesión y proxies. Cada hallazgo Alto/Medio de abajo lo volví a leer en el código antes de marcarlo CONFIRMADO.

---

## Crítico

Ninguno.

## Alto

### A1. Revocar una llave no cierra la sesión abierta con ella, y esa sesión puede registrar otra llave — CONFIRMADO

- **Dónde:** `app/Modules/WorkerAccess/Actions/RevokeCredential.php:24-30` (solo pone `revoked_at`; no mueve `valid_after`); `app/Modules/WorkerAccess/Support/WorkerSessionStore.php:105-114` (guarda `credential_id` en la sesión pero nunca revisa si esa llave sigue vigente); `app/Modules/WorkerAccess/Support/KeyAllowance.php:21-30` (una sesión `via=Key` puede registrar llaves sin más condición).
- **Escenario:** alguien registró una llave ajena en la identidad de la persona A (teléfono prestado, tableta compartida) y entró. RH ve la llave desconocida en «Accesos» y pulsa «Revocar». La sesión del intruso sigue viva hasta 8 h (30 min de inactividad); en ese lapso ve el portal de A y registra una llave nueva (`worker.key.store`), con lo que la revocación queda deshecha. Las llaves de dispositivo (marcas sin conexión) tampoco se revocan (`RevokeCredentialTest.php:66` lo fija así: «RH revokes them by reissuing»).
- **Impacto para el primer cliente:** el botón «Revocar» promete algo que no cumple. Con la llave se firman marcas de asistencia, la confirmación de semana, el acuse del contrato (art. 25 LFT) y aprobaciones de vacaciones/gastos: es la evidencia que la empresa presentaría ante una inspección o un juicio.
- **Arreglo:** en `RevokeCredential`, mover `valid_after` (`WorkerAccessState::moveValidAfter`) o hacer que `holding()` descarte la sesión cuya `credential_id` está revocada; y decidir explícitamente si «Revocar» también revoca las llaves de dispositivo.

### A2. La app probablemente no ve la IP real del cliente: todos los límites «por dirección» se comparten — PLAUSIBLE (depende del proxy de producción)

- **Dónde:** `.env.production.example:13` (`TRUSTED_PROXIES=*`) leído en `config/trustedproxy.php:20`. No hay manejo de `CF-Connecting-IP` ni `set_real_ip_from` en el repo.
- **Por qué:** con `*`, Laravel confía solo en `REMOTE_ADDR` (Traefik de Dokploy) y toma la IP no confiable más a la derecha de `X-Forwarded-For`. Si el dominio pasa por el proxy de Cloudflare, esa IP es la del borde de Cloudflare, no la de la persona.
- **Escenario:** una sola persona manda 30 seguimientos falsos por hora al canal de denuncias (`ComplaintsServiceProvider.php:56`) y bloquea el seguimiento para todos los que salen por el mismo borde. Lo mismo con `complaints-submit` (tope diario), `careers-apply`, `invitation-attempts`, `survey-answers`, `engagement-answers`, los throttles del portal y de Marcar (una planta entera comparte cubeta) y `demo-requests` (20 al día cierran el formulario de demo de la landing). Además, la IP que se guarda como constancia al aceptar una oferta (`CandidateStatusController::answer`) sería la de Cloudflare.
- **Impacto para el primer cliente:** el día del lanzamiento de una encuesta o a la hora de entrada, cientos de personas comparten una cubeta de throttle y empiezan a ver «Demasiados intentos»; o al revés, un tercero bloquea el canal de denuncias.
- **Arreglo:** `TRUSTED_PROXIES` = red de Traefik + rangos de Cloudflare (o `real_ip_header CF-Connecting-IP` en nginx). **Verificación de 1 minuto:** registrar `request()->ip()` una vez en producción y ver si sale una IP de Cloudflare. Si el dominio no está detrás del proxy de Cloudflare, este hallazgo no aplica.

## Medio

### M1. Registrar una llave nueva no pide prueba reciente — CONFIRMADO

- **Dónde:** `routes/worker-access.php:60-64` (`worker.key.*` sin `worker.proof`, que sí llevan las llaves de dispositivo en `:88-89`); `app/Modules/WorkerAccess/Http/Controllers/KeyController.php:77-86` (`allowed()` no mira `proofAt`).
- **Escenario:** A entra con su llave en un teléfono o tableta compartidos y no sale. B, dentro de los 30 min de inactividad, abre `/me/{slug}/key` y registra su propio passkey como llave de A. Desde entonces B entra y firma como A. La única señal es el correo «Llave registrada», y solo si A tiene correo.
- **Impacto:** suplantación persistente entre compañeros en plantas con dispositivos compartidos (justo el caso de asistencia).
- **Arreglo:** exigir `worker.proof` en `worker.key.options` y `worker.key.store` cuando la sesión es `via=Key` (la de enlace emitido por RH no la necesita: es la primera llave).

### M2. Entrar con SSO salta el 2FA de la cuenta y la sesión no queda confinada a la empresa del proveedor — CONFIRMADO (alcance acotado)

- **Dónde:** `app/Modules/Sso/Http/Controllers/SsoSignInController.php` (`callback`: `Auth::login($user)` directo) y `app/Modules/Sso/Actions/CompleteSsoSignIn.php` (basta ser miembro de la empresa con correo en un dominio probado).
- **Escenario:** una persona con correo `@a.com` es miembro de A y también de B (consultor, grupo de empresas). Quien administra el proveedor de identidad de A (o lo compromete) emite un token con ese correo y obtiene una sesión completa de la cuenta, con la que también entra a B, aunque la cuenta tenga 2FA. `sso.tenants` solo cuenta para la obligación de SSO, no limita la sesión.
- **Impacto:** bajo con una sola empresa cliente; crece con consultores y cuentas que pagan varias empresas. El personal de Humetría ya está excluido (`isStaff`).
- **Arreglo:** confinar la sesión abierta por SSO a las empresas de `sso.tenants` en `ResolveTenant` (404 en las demás hasta entrar con contraseña + 2FA).

## Bajo

### B1. El reporte compartido de Compensación sigue abierto si la empresa pierde el módulo — CONFIRMADO
- `app/Modules/Compensation/Http/Controllers/SharedReportController.php:32` revisa solo `$company->blocked`; el de Results (`Results/.../SharedReportController.php:31`) sí usa `stopped('nom035')`.
- Una empresa a la que se le quita Compensación sigue sirviendo sueldos por nivel por enlaces vigentes (hasta 7 días). **Arreglo:** `$company->stopped('compensation')`.

### B2. RH puede registrar una llave propia en la identidad de una persona sin correo, sin aviso a la persona — CONFIRMADO (decisión de diseño; choca con el modelo de amenaza «RH y la app»)
- `app/Modules/WorkerAccess/Actions/IssueAccessLink.php:65`: a una persona sin correo el enlace se le muestra a RH; no se rechaza si ya tiene llaves y `RegisterKey::tell()` no avisa a nadie. Solo queda la bitácora (`link_issued` con `delivered_by_rh`, `key_registered`).
- Con esa llave RH firmaría como la persona el acuse del contrato o la confirmación de semana. **Arreglo:** avisar en el portal en el siguiente ingreso con otra llave, o marcar la evidencia firmada con una llave nacida de un enlace que vio RH.

### B3. `/tickets` renueva boletos sin conexión con un boleto viejo, sin mirar `valid_after` ni llaves revocadas — CONFIRMADO
- `app/Modules/Attendance/Http/Controllers/OfflineController.php:50-58`. Un boleto copiado sigue dando lotes nuevos y el `context` (centro, versión del convenio). No sirve sin la firma de una llave vigente, por eso es Bajo. **Arreglo:** rechazar boletos emitidos antes del `valid_after` de la persona.

### B4. Sin `trustHosts` ni `URL::forceRootUrl` — PLAUSIBLE
- `bootstrap/app.php`. Si Traefik deja pasar un `X-Forwarded-Host` del cliente, las URLs armadas durante la petición usarían ese host. Los correos con enlaces sensibles van en cola y usan `APP_URL`, así que no hallé camino a robo de cuenta. **Arreglo:** `$middleware->trustHosts()` en producción.

### B5. El equipo de Spatie no viaja a los jobs — PLAUSIBLE (latente, hoy nada lo dispara)
- `app/Modules/Tenancy/Support/TenantContext.php:41`: solo `set()` llama a `setPermissionsTeamId`; un job hidrata `tenant_id` desde Context pero el `PermissionRegistrar` del worker de Horizon conserva el equipo del job anterior. Hoy ningún job, listener ni notificación llama a `can()`/`hasRole()`. **Arreglo:** fijar el equipo en `JobProcessing`, o una regla `arch()` que prohíba `can`/`hasRole` fuera de Http.

### B6. La dirección del proveedor de SSO acepta nombres que resuelven a la red interna — PLAUSIBLE
- `app/Modules/Sso/Http/Requests/SsoConnectionRequest.php:66-75` rechaza IPs literales pero no un nombre público que resuelva a una IP privada; `OidcDiscovery.php` le hace un GET desde el servidor. Solo https, solo el dueño de una empresa con plan Integral, y la respuesta no se refleja. **Arreglo:** resolver el host y rechazar rangos privados antes de pedir.

### B7. `DeliveryLedger::undelivered()` no filtra la empresa — PLAUSIBLE (latente)
- `app/Modules/Messaging/Support/DeliveryLedger.php:23`: filtra solo por los ids que recibe, que hoy salen de la base. Un llamador futuro con ids del request sería un oráculo entre empresas. **Arreglo:** agregar `where('tenant_id', …)`.

---

## Lo que revisé y está bien

- **Resolución de empresa** (`ResolveTenant`): solo miembros, 404 idéntico para superadmin y empresa inexistente, impersonación confinada a una empresa, roles releídos dentro del equipo.
- **Scope por empresa** (`BelongsToCurrentTenant`): lanza sin empresa actual. Los 62 `withoutGlobalScope(s)` fijan la empresa con `tenant_id` explícito, con una credencial hasheada, o solo iteran empresas en un cron con `enter()` por iteración.
- **SQL crudo y joins:** todo con bindings y atado a `tenant_id`; sin interpolación de entrada.
- **Ids ajenos en el cuerpo:** cada `*_id` se recarga con scope o por contrato antes de escribirse; los `user_id` enteros se validan contra `Members`.
- **Miembros y roles:** `{member}`, `{invitation}` y `{role}` se buscan dentro de la empresa; no se puede asignar un rol de otra empresa ni el de dueño, ni tocar los permisos del dueño; los permisos concedidos se validan contra el catálogo asignable de la empresa.
- **Permiso por ruta** (`RoutePermissions`): ruta fuera del mapa = 403; ningún POST/PUT/DELETE queda abierto con solo un permiso de lectura (los dos que lo parecen —cancelar visita de teletrabajo, canalización de Guía I— tienen su puerta propia).
- **Empresa suspendida / solo lectura / mantenimiento:** las escrituras se rechazan en el servidor (423), no solo en la UI.
- **Impersonación:** atada al usuario suplantado, con vencimiento, bitácora, sin heredar la confirmación de contraseña; al terminar vuelve solo a una cuenta de staff.
- **SSO (OIDC):** state, nonce (`hash_equals`), PKCE, issuer y audiencia verificados, endpoints solo https, correo verificado en dominio probado, nunca crea cuentas, staff excluido.
- **Portal `/me/{slug}`:** sin IDOR entre personas: gastos, vacaciones, expediente, teletrabajo, reclutamiento y push filtran por la persona de la sesión o por el aprobador actual. Sesión ligada a la empresa del slug, regenerada al entrar y salir, invalidada por baja, «No fui yo» y reemisión.
- **Enlaces de un solo uso:** hasheados, gastados con UPDATE condicional, con vencimiento; GET no los gasta. Sin redirecciones abiertas.
- **Checador:** la persona sale solo de la firma WebAuthn; desafíos de un solo uso (60 s) ligados a empresa, familia de acción y sesión; boleto offline con nonce único y pase HMAC ligado a empresa, persona y llave.
- **Denuncias públicas:** el código fija la empresa; clave de ~100 bits guardada en sha256, `hash_equals`, mismo trabajo exista o no la referencia; sin adjuntos.
- **Reclutamiento público:** cookie de seguimiento con HMAC de empresa + candidato + vencimiento; CV validado por contenido, nombre UUID, disco privado, descarga como adjunto.
- **Encuestas (NOM-035, clima, personalizadas, tableta):** candado + UPDATE condicional contra doble envío; respuestas validadas contra la definición de la versión.
- **Webhooks:** Meta con HMAC sobre el cuerpo crudo y `hash_equals` (secreto vacío = 403); Resend con firma Svix y tolerancia de tiempo; tope de tamaño.
- **Invitaciones:** token hasheado, `lockForUpdate`, una cuenta con otro correo recibe 403.
- **Archivos:** rutas armadas en el servidor, validación por contenido, logos sin SVG, imágenes recodificadas, `films.show` con regex estricta.
- **CSP y sesión:** sin `unsafe-inline`, `frame-ancestors 'none'`, `form-action 'self'`, HSTS; cookie segura, cifrada, `lax`, `http_only`; sin CORS.
- **Mass assignment:** no hay `$guarded = []`, `unguard` ni `fill/create($request->all())`.
- **Consola de plataforma:** `manage-tenants`, `view-audit`, `manage-platform-users` niegan por defecto; solo el superadmin pasa por `Gate::before`.

## Lo que no cubrí

- No corrí tests ni probé contra producción: A2 y B4 dependen de la configuración real de Cloudflare/Traefik.
- El login con contraseña, 2FA y passkeys de Fortify (paquete) y el panel de Horizon solo los revisé por configuración.
- La consola del superadmin (Billing, Operations, Announcements) la revisé por sus Gates, no controlador por controlador.

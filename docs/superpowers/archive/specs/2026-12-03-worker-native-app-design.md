# App nativa de la persona trabajadora — diseño

Estado: **Aprobado** por el dueño (2026-12-03), con sus puntos «(propuesta)» incluidos. Construido solo el proyecto vacío de la app.
«Decidido» es lo que el dueño resolvió antes de aprobar.

## 1. Intención

La PWA funciona, pero una app en las tiendas da más seriedad, se instala sin el «Agregar a inicio» manual y abre la puerta a
lo que el navegador no da (Isla Dinámica, widgets, recordatorios locales, NFC).

**Reemplaza todo el portal web de la persona** (`/me/{slug}`): no se mantienen dos. (Decidido.)

## 2. Metas, no metas y fracasos

**Metas:** todo lo que hoy hace la persona en `/me`, en una app Flutter para iPhone y Android; registro del teléfono sin
contraseñas; marcaje con y sin conexión al menos tan confiable como hoy; marca de cada empresa dentro de la app.

**No metas:** el panel de RH; llevar a la app las encuestas anónimas por enlace, el canal de denuncias, la página de empleos y
la postulación, los reportes compartidos o la pantalla del QR de un centro (siguen en web); tabletas; copiar el diseño de React
pantalla por pantalla; ícono o nombre por empresa.

**Fracasa si:** una marca hecha se pierde; alguien registra el teléfono de otra persona sin que RH lo haya autorizado; una
respuesta anónima queda ligada a un teléfono; la ubicación se captura fuera del momento de marcar; quedan dos portales.

## 3. Decisiones del dueño

1. La app sustituye al portal web; desaparece la PWA.
2. Una sola app «Humetría» en las tiendas. Logo y color de la empresa dentro de la app, desde el primer ingreso. Ícono propio
   por cliente: no ahora (se puede agregar después como ícono alterno empacado en una versión).
3. Un teléfono se registra **solo con invitación de RH**. Desaparece «pedir un enlace a mi correo».
4. Desarrollo en macOS con simuladores de iOS y Android. Se desarrolla antes de cerrar las cuentas de las tiendas.
5. Una llave en el chip del teléfono sustituye a las llaves de acceso (passkeys) de la persona trabajadora.
6. Todos marcan con la app; no habrá marcaje desde computadora ni navegador (exige enmendar la norma de jornada, 4.3 y 4.4).
7. El portal web se congela hasta el corte; ninguna empresa real lo usa todavía.
8. Cuentas de las tiendas a nombre de persona física, por ahora.
9. Aspecto: diseño propio de Humetría con los controles de cada sistema, sobre los paquetes `material_ui` y `cupertino_ui`
   (aprobados como base tras una prueba desechable en iPhone y Android).

## 4. Enfoques

| Enfoque | A favor | En contra |
|---|---|---|
| **A. Todo en Flutter** | Una sola experiencia; todo lo nativo disponible | API nueva y cada pantalla rehecha |
| B. Híbrido: marcar nativo, resto web dentro de la app | Menos trabajo | Mantiene el portal web |
| C. Envolver la PWA (Capacitor) | Lo más barato | No es Dart; se siente web; riesgo de rechazo en Apple |

**Elegido por el dueño: A**, porque B y C conservan el portal web que se quiere dejar de mantener.

## 5. Identidad y acceso

- **Invitación** (como hoy: «Accesos» → invitar a una persona o a un centro, o reemitir; correo o WhatsApp; 48 h, un solo uso).
  El enlace abre la app. Sin la app instalada abre una página web mínima que lleva a la tienda; tras instalar, la persona vuelve a
  tocar el enlace o escanea su QR desde la app. Abrir esa página **no gasta** el enlace. (propuesta) Cuando RH muestra el enlace
  una vez en el panel, lo muestra también como QR.
- **Llave del teléfono** (decidido): la app crea una llave ECDSA P-256 no extraíble en el Secure Enclave
  o el Android Keystore, usable solo tras huella, cara o el código del teléfono. **Sustituye a las llaves de acceso (passkeys)** de
  la persona trabajadora. Motivos: firma sin conexión sin depender del proveedor de contraseñas (en la prueba del 2026-11-20
  Android firmó 3 de 5 sin conexión y Chrome en iPhone falló), no se sincroniza a otro aparato, y queda un solo camino de firma.
  El servidor ya verifica llaves así (`worker_device_keys`, el plan B). Alternativa descartada: passkeys nativas, que conservan la
  llave actual pero mantienen dos caminos y esos fallos.
- **Evidencia:** hoy la llave de acceso cuenta como identidad fuerte y la del teléfono es el plan B. (propuesta) La llave del
  teléfono creada con invitación de RH y respaldada por hardware cuenta como fuerte; exige enmendar `docs/normas/jornada`
  (5.1, 5.3 y el texto del acuerdo) **antes** del código; el plan B figura ahí como pendiente del dueño. Sin atestación de la
  tienda en la primera versión: el servidor no puede comprobar que la llave vive en hardware y confía en la app (propuesta;
  agregar App Attest y Play Integrity cambiaría dependencias y la prueba de la etapa 0).
- **Una firma por acción**, como hoy: cada marca, aceptación del acuerdo, lectura y respuesta de la semana, corrección y acuse de
  contrato se firma con la llave (huella o cara cada vez) y el registro guarda qué llave firmó. Las filas anteriores conservan su
  referencia a la passkey, y esas llaves se guardan durante el plazo de conservación (criterio 7). (propuesta)
- **Un teléfono activo por persona** (propuesta): registrar otro revoca el anterior. Teléfono perdido o nuevo: RH reemite.
  Cada registro avisa a la persona por correo con «No fui yo»; esa página sigue en web y queda fuera de la asociación de enlaces.
  «No fui yo» no viaja por WhatsApp (sería una credencial, como hoy): de quien no tiene correo, RH ve el registro en «Accesos».
- **Sesión:** se abre firmando un reto con la llave. Se conservan las reglas de hoy: 30 min sin uso, 8 h máximo, prueba reciente de
  5 min (otra firma) en lo delicado. El código de seis dígitos por correo desaparece.
- **Varias empresas** (propuesta): un teléfono puede tener a la persona en más de una, con una llave por empresa y un selector.
- **Revisores de las tiendas:** un acceso reutilizable que solo existe en la empresa demo, apagable por configuración.

## 6. Qué entra

### Primera versión

| Área | Contenido |
|---|---|
| Inicio | Las secciones que cada herramienta ofrece (contrato `WorkerSection`), según empresa y persona |
| Asistencia | Marcar (QR, geocerca, campo, remoto), sin conexión con cola, Mi semana (confirmar, objetar), correcciones, acuerdo |
| Vacaciones | Saldos, solicitar, cancelar, finiquito y su acuse, aprobar equipo |
| Gastos | Pedir, comprobar con fotos y archivos CFDI, aprobar equipo |
| Ingreso | Documentos, datos, contrato y su acuse |
| NOM-035 y difusión | Política y acuse, mensaje de apoyo |
| NOM-037 | Listas, evidencias, visitas, documentos, equipo, avisos |
| Ley Silla | Página, aportes, reporte de asiento, acuse |
| Clima | Clima del equipo y retroalimentación del jefe |
| Organización y reclutamiento | Mi equipo, contratación, vacantes internas |
| Ajustes | Avisos por WhatsApp, salir, quitar este teléfono |
| Nativo | Push, recordatorio local por horario (se puede apagar), contador de jornada (Isla Dinámica y pantalla bloqueada en iPhone; notificación fija en Android) |

### Después

Aviso de llegada al centro en iPhone (permiso «al usar la app»; exige decirlo en la norma y el acuerdo), widgets, botón en Centro
de control o ajustes rápidos, NFC. **Descartado por ahora:** detectar la llegada en Android (ubicación en segundo plano).

Límites conocidos: la Isla Dinámica muestra una actividad hasta 8 h y la pantalla bloqueada hasta 12; el contador se inicia al
marcar con la app abierta. Las partes de Isla Dinámica y widgets se escriben en Swift y Kotlin.

## 7. Cómo se construye (decidido el qué; el resto, propuesta)

- **Repositorios:** una carpeta `humetria/` con el repositorio Laravel con Inertia y el proyecto Dart aislado, cada uno en su
  carpeta; el entorno de desarrollo accede a los dos (decidido). (propuesta) Nombres `backend/` y `app/`. (propuesta) `app/` es su propio repositorio git, con su `CLAUDE.md` y su
  CI; el contrato de la API vive en `backend/`; un trabajo que toca ambos son dos PRs. Por ahora la app vive en `humetria-app/`,
  junto a este repositorio; mover ambos queda para cuando se cierren los trabajos abiertos.
- **API:** JSON bajo `/api/worker/v1`, controladores delgados sobre las Actions y contratos que ya usa el portal; cada módulo
  expone la suya. Autenticación con tokens de Laravel Sanctum atados a la llave del teléfono (dependencia por aprobar).
  Mismo aislamiento por empresa (404), mismos límites de peticiones y las mismas reglas de privacidad: un test afirma que
  ninguna respuesta de la API lleva respuestas anónimas.
- **Compatibilidad:** hay apps viejas en la calle. Dentro de `v1` solo se agrega; el servidor puede exigir una versión mínima y la
  app muestra «Actualice». El regreso nocturno de producción no puede romper la API.
- **Marcas sin conexión:** se conserva el protocolo actual (boletos, pase, entrega sin sesión). La cola vive en el teléfono y solo
  se borra cuando el servidor responde.
- **Push:** Firebase Cloud Messaging sustituye a Web Push. El aviso sigue llevando solo su tipo; el texto es fijo en la app.
  Cambia el aviso de privacidad: Google, y Apple en iPhone, reciben el identificador del teléfono y el tipo. Hoy el aviso viaja
  cifrado hasta el teléfono; se deja de cifrar así (propuesta; conservarlo exige descifrar en la app y una extensión en iPhone).
- **Enlaces:** las direcciones que hoy salen por correo y WhatsApp (`/me/{slug}/…`, `access/{token}`, `m/{code}`) no cambian; pasan a
  abrir la app (Universal Links y App Links), con la página mínima como respaldo. Las de encuestas y denuncias quedan fuera de la
  asociación y abren el navegador.
- **Encuestas anónimas desde el inicio:** como hoy en el portal, la app muestra el enlace de la encuesta pendiente y lo abre en el
  navegador del teléfono, nunca dentro de la app; no lo guarda ni lo registra, con un test que lo exija. (propuesta)
- **Interfaz** (decidido): controles propios de cada sistema (regresar, interruptor, diálogos, fechas). La prueba mostró que el
  color de la marca, la tipografía en iPhone y los textos de los selectores (de «usted») se fijan a mano en el tema.
- **Diseño:** se toman flujos, textos (de «usted», es-MX), tokens y reglas; las pantallas se diseñan para móvil en un lienzo y se
  aprueban antes de construir, en claro y oscuro. La paleta de cada empresa la calcula el servidor, como hoy. Antes del primer
  ingreso la app se ve Humetría.
- **Calidad:** las reglas no negociables aplican a Dart: TDD, análisis estricto sin supresiones, cobertura ≥ 90 % y CI en su repositorio.
  Las pruebas corren en CI; al principio iOS se compila en la Mac del dueño. La mutación semanal sigue solo en PHP.
- **Errores y medición:** errores a PostHog sin persona ni datos; sin grabación de pantalla ni analítica de uso.
- **Teléfonos mínimos** (propuesta): iOS 16.4 y Android 10. Un teléfono sin bloqueo de pantalla no puede registrarse.
- **Dependencias:** cada paquete de Flutter y del servidor (Sanctum, envío por FCM) se aprueba por nombre al planear su etapa.

## 8. Etapas

Cada una tiene su plan y su PR.

0. **Prueba en teléfonos reales** (desechable): llave en hardware que firma sin conexión y que el servidor verifica; enlace que abre
   la app; push. Si la llave en hardware no es viable desde Flutter, se vuelve a este documento.
1. **Cimientos:** norma enmendada, proyecto, CI, API de acceso, registro, inicio, marca de la empresa.
2. **Asistencia** completa, con push.
3. **Resto de módulos.**
4. **Recordatorio y contador de jornada.**
5. **Tiendas y corte:** publicar, enlaces apuntando a la app, borrar el portal web, el service worker y Web Push; actualizar
   `CLAUDE.md`, manuales, aviso de privacidad, demo guiada, sitio público y Humi.

Hasta el corte el portal web sigue vivo **sin funciones nuevas** (decidido). El corte es de una vez, sin migrar sesiones ni llaves:
ninguna empresa real lo usa todavía.

## 9. Tiendas

Requiere el programa de Apple (99 USD al año) desde la etapa 0: sin él no hay push, enlaces asociados ni TestFlight. Google Play,
25 USD. Con cuenta personal el vendedor aparece con el nombre legal del dueño y Google exige 12 probadores durante 14 días; con
cuenta de empresa se necesita D-U-N-S. **Decidido:** cuentas de persona física, por ahora.

## 10. Lo que se acepta

- Quien no pueda o no quiera instalar la app se queda sin vacaciones, acuses, gastos ni marcaje desde su teléfono.
- Se pierde el ícono y el nombre de cada empresa en la pantalla de inicio.
- Un error en la app tarda en corregirse lo que tarde la revisión de la tienda.
- La demo comercial del portal deja de verse en el navegador; hará falta mostrarla desde un teléfono o simulador.

## 11. A cargo de quien construye

Arquitectura interna de la app (estado, navegación, carpetas), forma de cada recurso de la API, almacenamiento de la cola,
paquetes candidatos (a aprobar), y revisar cada página actual de `/me` para que ninguna función se quede fuera.

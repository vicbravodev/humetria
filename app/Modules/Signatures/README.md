# Signatures

Firmas: el **acta** de cada documento que una persona (o una cuenta) firma, y su manifiesto canónico. Diseño:
`docs/superpowers/specs/2026-12-05-worker-signatures-design.md` (§8).

## El acta (`signatures`)

- Empresa; quién firma, **exactamente uno**: la persona (`signer_employee_id`) o la cuenta (`signer_user_id`), con su nombre de ese momento.
- El documento: tipo con el prefijo del módulo (`disclosure.policy`), referencia, título y **texto congelado** (cifrado), y la huella
  del archivo cuando el documento es un PDF.
- El trazo: **solo coordenadas** enteras en una caja de 1000 × 400 (de 1 a 40 trazos, de 2 a 500 puntos cada uno, 4 000 en total),
  sin presión, velocidad ni tiempos (`Data\Stroke`).
- Cómo se firmó (`SignatureMethod`): con llave (de la persona o de la cuenta, nivel fuerte), que guarda la respuesta completa, una
  copia de la llave pública y dónde firmó (`key_rp_id`, `key_origin`) para volver a verificar aunque la llave se revoque o se borre
  o cambie el dominio; con la llave del teléfono de la app (`app_key`, nivel fuerte), que guarda la copia de la llave pública, la
  persona como _user handle_ y la firma (`assertion.signature`), sin `rp_id` ni origen; o en la tableta con gafete y PIN (nivel
  medio), que guarda el gafete.
- Código de verificación único y la hora UTC. **Sin dirección IP** y sin `updated_at`.
- Solo inserción (trigger de Postgres): nadie la cambia, borra ni vacía; solo las filas de la empresa demo se borran, para reiniciarla.
  Id UUID v4 aleatorio.

## El manifiesto (`Support\Manifest`)

`json_encode` (`JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`) de, en este orden: versión, empresa, firmante (tipo, id, nombre),
documento (tipo, referencia, título, huella del texto con `\r\n` leído como `\n`, huella del archivo), huella del trazo y el id del
acta como número único. Su SHA-256 es el reto que firma la llave. El logo y el color **no entran**: el acta se imprime con la marca
vigente.

## Firmar (`Contracts\DocumentSignatures`, `Support\Signing`)

- Cada módulo que pide firmas implementa `Contracts\SignableSource` y lo etiqueta con `SignableSource::TAG`: entrega el documento ya
  armado (`find`, que también autoriza: `null` si no se le pidió a ese firmante o la respuesta no vale) y registra su acuse con el id
  del acta (`signed`, dentro de la transacción del acta; `false` = el documento ya no está vigente).
  La primera fuente real es `Disclosure\Support\PolicySignableSource` (`disclosure.policy`): sirve de modelo para las demás. Su
  ruta vieja de un toque queda solo para quien no tiene llave (`worker.keyless`, de `WorkerAccess`).
- Una fuente cuya página propia en el portal pide prueba reciente (`worker.proof`) implementa además `Contracts\ReadBehindProof`
  (hoy `seating.risks` y `onboarding.contract`): `Http\Middleware\RequireProofWhereModuleDoes` pide entonces esa misma prueba en
  `signatures.portal.show` y `signatures.portal.print`, salvo en la página donde aterriza una firma recién hecha. Los POST no la
  piden: la llave es la prueba.
- `beginWithWorkerKey`, **después del trazo**: sortea el id del acta (el número único del manifiesto), congela el documento, el nombre
  de ese momento (`Newcomers`: firma también quien tiene el perfil incompleto, no quien no tiene nombre) y el trazo en caché, cifrados, por `signatures.pending_seconds` (60), y pide a `WorkerAccess` las opciones
  cuyo reto **es** la huella del manifiesto. Un trazo sobre un documento sin trazo es `InvalidArgumentException`; los controladores contestan 422 en el campo `stroke` solo a ese caso, y cualquier otra falla sigue siendo lo que es.
- `beginWithAccountKey`: lo mismo para una cuenta (la Comisión, quien declara) con una de sus llaves de acceso (laravel/passkeys,
  vía Fortify, `Support\AccountKeys`): el reto es la huella y solo se permiten las llaves de esa cuenta. `null` si la cuenta no
  tiene llave: la contraseña no basta. El acta copia la llave pública y el _user handle_ (un HMAC binario, guardado en base64url),
  porque la fila `passkeys` se borra con la cuenta.
- `beginWithAppPhone` y `completeWithAppPhone`, desde la app (`docs/api/marcar.md` §3): el reto es la huella en base64url y el
  teléfono de la sesión de la app firma `sign:` + sus 32 bytes (`Signing::APP_PURPOSE`; una firma de marca o de entrada no es
  acta). Lo comprueba `WorkerAccess` (`WorkerApp::proof`): debe ser el teléfono vigente de la persona que empezó, si no es
  `unverified`; lo demás, como `complete`.
- `signWithBadge`, en la tableta: el PIN ya lo verificó la tableta, así que no hay reto; el gafete debe seguir en uso y ser de esa
  persona (`WorkerBadges::stillValid`), si no (o con un id que no es UUID) es `unverified` y no se escribe nada; el trazo es obligatorio y el documento debe
  firmarse en tableta (`onTablet`). Vuelve a pedir el documento al módulo y escribe acta (nivel medio, con el gafete, sin respuesta
  de llave) y acuse juntos, como `complete`.
- `complete`, una sola vez por pendiente: la llave debe ser de la misma persona o cuenta (si no, `unverified`); el módulo, preguntado otra vez
  con el mismo firmante y la misma respuesta, debe dar el mismo texto y archivo (si no, `changed`); el acta y el acuse se escriben
  juntos o nada: `$apply($signatureId, $frozen)` recibe el documento congelado, el que se firmó, y es el que el módulo acusa. Log `signatures.recorded` con `signature_id`, `kind` y `method`, nunca texto, trazo ni respuesta.
- `Support\StoredAssertion::holds` vuelve a verificar un acta desde sus columnas: el manifiesto, el texto (si aún se descifra) y, con
  llave, la respuesta guardada contra la copia de la llave pública, en el `rp_id` y el origen guardados (la del teléfono de la app,
  su firma de `sign:` + la huella con `WorkerAccess\Contracts\DeviceKeys`); nunca pregunta si la llave
  sigue viva ni cuál es el dominio de hoy.

## Las páginas (`Support\SignPages`, `Support\ActaPrint`)

- Panel: `tenant.signatures.show|options|store` en `admin/{tenant}/sign?kind=…&reference=…` (y `sign/options`), como el
  portal; el sindicato no las ve (`ComplianceRoutes`). Cualquier miembro (sin permiso del catálogo, `RoutePermissions::EXEMPT`): el módulo dueño decide en `find` a quién se lo pide. Nunca al suplantar
  (`ForbidWhileImpersonating`, 404). Sin llave en la cuenta, `options` responde 409 `no_key` y la página manda a Seguridad.
- Portal: `signatures.portal.show|options|store` en `me/{tenant}/sign?kind=…&reference=…` (y `sign/options`): el documento
  va en la query, nunca en la ruta, porque una dirección de la persona no lleva valores libres (`RouteSecurityTest`). Se arma con
  `route('signatures.portal.show', ['tenant' => $slug, 'kind' => $kind, 'reference' => $reference])`. La query se lee con los
  mismos patrones en los dos (`SignPages::KIND`, `SignPages::REFERENCE`): si falta, es una lista o no cuadra, 404.
  Sin llave en uso no hay lienzo: «Crear mi llave» y, si el módulo da `unsignedUrl`, «Confirmación sin firma».
- El `kind` lo reclama un solo `SignableSource` (dos que lo reclaman son `LogicException`; ninguno, 404). `options` empieza la
  firma y guarda en la sesión qué pendiente es de qué documento y firmante; `store` solo completa ese (si no, 404). Respuesta:
  `{redirect}` firmado, 409 `changed`, 422 `unverified`; cada rechazo escribe `signatures.refused`.
- Firmado, `show` muestra el acta recién hecha (o la última de ese documento y firmante) con su enlace a imprimir.
- El acta imprimible: `tenant.signatures.print` y `signatures.portal.print` (solo las actas de la persona). En el panel, quien
  firmó siempre imprime la suya. Cada impresión va a la bitácora (`signatures.printed`); si el texto ya no se descifra lo
  dice, nunca imprime un bloque vacío. El acta de otra persona pide dos cosas:
    - la habilidad de la fuente (`ability()`); sin ella, 403;
    - y `mayPrint($kind, $reference, $userId)`: la fuente decide, para esa acta y esa cuenta, si su registro sigue siendo del
      módulo y si es de un centro que las páginas del propio módulo le dejan ver a la cuenta. Si dice que no, 404, como esas
      páginas.

    Sin `mayPrint`, un integrante de la Comisión de otro centro que tenga el id imprimiría el acta, con nombre y quizá datos de
    salud. Por eso toda fuente nueva lo implementa con la misma restricción de centro que sus páginas. Ejemplos:
    - Ley Silla: la Comisión solo ve sus centros (`Seating\Support\CenterAccess::visibleTo`);
    - Difusión: RH ve todos los centros, y basta con que el acuse siga siendo de la empresa.

- El lienzo (`components/humetria/signature-pad.tsx`) solo manda coordenadas en una caja de 1000×400 (`lib/signature-stroke.ts`),
  nunca una imagen; «No puedo trazar» firma solo con la llave. Ninguna página de firmas se graba (`UNRECORDED`).
- La verificación pública (`signatures.verify`, `v/{code}`): el QR del acta impresa (`Support\VerificationQr`) abre esta página sin
  cuenta, sesión ni cookies (`routes/signatures-public.php`), `no-store`, sin referrer, `noindex`, 30 por minuto por dirección
  (`signatures-verify`), sin medición ni SSR. Busca el acta de cualquier empresa por su código y entra a esa empresa para su marca.
  Dice empresa, tipo de documento (`Support\DocumentKinds`, nunca el título), fecha, método, huella, iniciales
  (`Support\AbbreviatedName`) y si verifica (`StoredAssertion::holds`), con matiz: un acta de tableta solo comprueba su huella (no hay
  llave), y una cuyo texto ya no se descifra coincide con la huella guardada pero no hay texto que comparar. Nunca el texto, el trazo,
  el título ni el nombre completo. Un código desconocido da el 404 de cualquier dirección.

## La tableta del centro (`TabletController`, `Support\TabletTicket`)

- «Documentos por firmar» en `a/{slug}/sign` (`signatures.tablet.show|identify|open|sign`, `routes/signatures-tablet.php`), donde
  llega la cookie de la pantalla. Solo empresas con Asistencia (`ResolveDeviceTenant`) y solo en una pantalla emparejada a la que RH
  permitió marcar (`Attendance\Contracts\PairedScreens`); cualquier otra causa, el mismo 404 antes de leer el gafete. Como los pasos
  con gafete del kiosco, van con las cookies de la sesión y su revisión de CSRF (`X-XSRF-TOKEN`). Limitador `signatures-tablet`: por
  pantalla, por dirección y por gafete escrito.
- `identify`: gafete + PIN (`WorkerBadges::verify`); toda falla da `not_recognized` y nada de nadie. Solo entonces lista, de todas las
  fuentes (`SignPages::waitingFor`), los documentos `onTablet` y con trazo de esa persona (nunca contrato, equipo ni visitas).
- Cada respuesta da un boleto de un solo uso, ligado a la pantalla y al gafete, que vive `signatures.tablet_reading_seconds` (600, el
  tiempo para leer un documento largo; la pantalla igual se cierra tras `signatures.tablet_idle_seconds`, 60, sin un toque); uno
  gastado, vencido, de otra pantalla o de un gafete que ya no vale da `start_over`. `open` entrega el texto y un boleto ligado
  además a **lo que se mostró** (tipo, referencia y huella de título, texto y archivo). `sign` solo acepta ese boleto, el trazo
  (obligatorio) y el PIN del mismo gafete otra vez (otro, `not_recognized` con un boleto nuevo para reintentar); si el documento
  ya no es el que se mostró, `changed` y nada se escribe. Firma con `signWithBadge`: acta de nivel medio con el gafete.
- La página no trae nada de nadie; lo de la persona vive solo en la memoria de la página, nunca en la dirección ni el historial.
  Sin tocarla `tablet_idle_seconds`, olvida a la persona y vuelve al gafete; sin nadie identificado, vuelve al código del centro.
  «No puedo trazar» dice «Firme desde su celular o pida a RH la hoja en papel».

## Lo que otros módulos leen (`Contracts\SignatureRecords`)

`summaries($ids)`: por id, el folio (`ACT-año-…`, año en hora de México, `Support\SignatureFolio`), quién firmó, cuándo
(`d/m/Y H:i`, hora de México), el nivel («Firmado con su llave», «Firmado en la tableta») y el código de verificación. Los ids
que no son actas de la empresa no vuelven.

`counts()` (`Data\SignatureCounts`), para Humi: las actas de la empresa por módulo (lo que va antes del punto del tipo:
`disclosure`, `seating`…) y nivel (`strong`, `medium`), contadas en una sola consulta agrupada, y lo que cada módulo espera
firmar: la suma del `pendingCount()` de sus fuentes, solo los módulos con algo pendiente. Nunca quién, qué ni folio.
`pendingCount()` cuenta lo mismo que la fuente ofrece firmar (una evaluación de riesgo, solo cuando ya se puede firmar) y
da 0 si la empresa no tiene el módulo; la semana siempre da 0, porque lo que falta contestar lo cuenta Asistencia.
`Assistant\Support\Readers\SignaturesReader` dice cada módulo solo a una empresa que lo tiene y a quien ve su área.
Criterios: `docs/normas/firmas/criterios.md` (Humi los busca).

## Fronteras

Nada liga un acta con una respuesta anónima: `Responses`, `Engagement`, `Campaigns`, `Surveys` y `Complaints` no usan este módulo
(`tests/Unit/ModuleBoundariesTest.php`).

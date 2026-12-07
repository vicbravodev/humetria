# Firma por documento (acta de firma): diseño

Fecha: 2026-12-05 · Estado: **Aprobado** por el dueño el 2026-12-05 (nada construido) · Tamaño: proyecto, un solo PR.
Lo marcado **(mi decisión)** no lo pidió el dueño y quedó aprobado con el diseño; **(decidido)** lo resolvió él;
**(pendiente, abogado)** espera a un abogado.

## 1. Intención

Que una persona firme en digital, desde su celular o la tableta del centro, los documentos que hoy se confirman con un
botón o se imprimen para firmarse, con una firma visible y evidencia que se pueda mostrar a la autoridad. Imprimir queda
para cuando de verdad hace falta.

**Metas.** Cada firma ligada a un texto exacto e inalterable; un trazo visible; una hoja de evidencia imprimible y
verificable; una sola pieza que usen todos los módulos.

**No metas.** Firma electrónica avanzada o e.firma; constancia NOM-151; generar PDF en el servidor; firma sin conexión;
firmas de terceros sin cuenta ni expediente; rehacer firmas pasadas.

**Anti-metas (sería un fracaso).** Una firma guardada que el sistema pueda estampar; cualquier liga entre una firma y una
respuesta anónima; prometer «validez igual a la autógrafa».

## 2. Cómo está hoy (verificado en `main`, #253)

- El contrato se acusa con la llave de la persona; el acuerdo de registro de jornada y la semana, con llave o, en la
  tableta, con gafete y PIN.
- Acuses de difusión, teletrabajo, equipo, autorización de visita, riesgos (Ley Silla) y constancia de vacaciones: un
  botón tras una prueba reciente (llave o código por correo). No guardan con qué se probó ni firman nada.
- La constancia de vacaciones se calcula al vuelo: lo que la persona confirmó no queda congelado.
- **La llave no firma el texto.** El reto es aleatorio (`WebAuthnCeremony::assertionOptions`); la huella del documento solo
  entra en la llave de caché del servidor, y la respuesta de la llave no se guarda. Por eso una firma pasada no se puede
  volver a verificar. El criterio C-16 de reclutamiento dice «su huella SHA-256 va en el reto»: hoy no es así.
- No hay dibujo en pantalla, generador de PDF ni verificación pública de documentos.

## 3. Lo que dice la ley (LFT, última reforma DOF 14-05-2026)

- 776-VIII admite la firma electrónica como prueba. 836-B: solo la avanzada se equipara a la autógrafa. 836-D: lo
  impugnado puede ir a peritaje sobre integridad.
- 802: un documento privado se suscribe con firma autógrafa o huella digital (del dedo).
- 101: el recibo impreso exige firma autógrafa; el CFDI lo sustituye. 33: finiquitos y convenios se ratifican.
- 132-XXXIV: el registro electrónico de jornada hace prueba plena si se acredita que fue acordado.
- 804: contratos, mientras dure la relación y un año después.

**(pendiente, abogado)** Valor de un trazo en pantalla, tesis aplicables, Código de Comercio, NOM-151.

## 4. Caminos considerados

| Camino | A favor | En contra |
|---|---|---|
| A. Firma guardada que se estampa | rápida | nada la liga al acto; quien controle el sistema la puede poner donde sea |
| **B. Acta de firma por documento** | liga persona, texto y momento; usa las llaves que ya existen | cada módulo congela su documento |
| C. B + proveedor certificado (NOM-151 / e.firma) | más fuerza probatoria | costo por documento y dependencia nueva |

**El dueño eligió B** (2026-12-05). C queda para después: la huella guardada permite sellarla entonces.

## 5. Qué ve la persona

```
 Leer documento ──► Trazar su firma ──► Confirmar con su llave ──► «Firmado»
 (texto completo)   [ ________ ]         (huella, rostro o PIN)      Ver mi acta
                    Borrar · No puedo trazar
```

- El trazo se hace **cada vez**. No se guarda para reusarse.
- «No puedo trazar» **(mi decisión, accesibilidad)**: firma solo con la llave; el acta lo dice y muestra su nombre.
- La encuesta y el portal tratan de «usted».
- Después de firmar, la persona puede ver e imprimir su acta desde su portal.

## 6. Niveles de evidencia

| Nivel | Cómo | Se llama |
|---|---|---|
| Fuerte | llave de la persona | «Firmado con su llave» |
| Media | tableta: gafete + PIN + trazo | «Firmado en la tableta» |
| Sin firma | prueba por código de correo, sin llave | «Confirmación sin firma» (como hoy) |

**(decidido)** Quien no tiene llave ni tableta sigue confirmando con código, rotulado así, y se le invita a crear su
llave. La lista en papel y el registro manual se conservan.
**(mi decisión)** Una confirmación sin firma no genera acta, folio ni QR: queda como hoy en su módulo. El contrato y el
acuerdo de jornada nunca la admiten. Rechazar equipo también se firma, con su motivo en el texto.

## 7. Dónde se firma

| Documento | Firma quién | Trazo | Tableta |
|---|---|---|---|
| Acuse de política (difusión) | persona | sí | sí |
| Acuses de documentos de teletrabajo | persona, o integrante de la Comisión con cuenta | sí | solo persona |
| Respuesta sobre equipo (recibe o rechaza) | persona | sí | no |
| Autorización de visita | persona | sí | no |
| Acuse de riesgos (Ley Silla) | persona | sí | sí |
| Constancia anual de vacaciones | persona | sí | sí |
| Acuse del contrato | persona | sí | no |
| Acuerdo de registro de jornada | persona | sí | sí |
| Confirmación u objeción de semana | persona | **no** (es semanal) | como hoy |
| Evaluación de riesgo (Ley Silla) | integrante de la Comisión | sí | no |
| Constancia «la norma no aplica» | quien declara, con cuenta | sí | no |

**Acuerdo de jornada y primera marca.** Hoy la persona puede aceptarlo dentro de la marca (la misma firma sirve para las
dos) y, en la tableta, dentro del paso de gafete y PIN. **(decidido)** Un paso aparte «leer, trazar, firmar»
una vez por versión, antes de marcar; las marcas sin conexión siguen exigiendo el acuerdo aceptado antes.

**Cuándo vence un acta (mi decisión):** cada módulo conserva su regla de hoy. Riesgos: solo una evaluación nueva firmada
(cambiar medidas no vuelve a pedirla). Vacaciones: solo la reemisión de la constancia. Contrato: cambio de términos.

**Cuentas (decidido):** la evaluación de riesgo no queda firmada sin la llave. La declaración «no aplica» surte efecto
como hoy y firmar su constancia es un paso aparte, para no detener la configuración inicial.

**Acuses de un toque (decidido):** todos los de la tabla pasan a trazo y llave; la semana queda sin trazo.

Tableta **(mi decisión)**: fuera el contrato (salario en pantalla compartida), equipo y visitas (teletrabajo).

**Sigue en papel o fuera:** la firma válida del contrato (C-16, hasta que un abogado diga otra cosa); finiquito y
convenios (33); recibos de pago (CFDI); reglamento de la comisión mixta y actas de varias partes (se sigue subiendo el
escaneo); informe de resultados, cuyo responsable puede no tener cuenta **(mi decisión)**; solicitudes y aprobaciones
internas (permisos, gastos, correcciones), que no piden firma; carteles. **Nunca:** encuestas anónimas ni denuncias.

## 8. El acta

**Documentos sin texto (mi decisión).** Si el documento es un PDF subido (teletrabajo), el manifiesto lleva la huella de
los bytes del archivo, el acta imprime sus datos y esa huella, y el archivo ya no se puede borrar. Equipo y visitas no
tienen documento: se redacta la declaración que la persona firma, y el dueño revisa ese texto.

Módulo nuevo `Signatures` **(mi decisión)**. Cada acta guarda: empresa; quién firma (persona o cuenta) con su nombre de
ese momento; módulo, tipo y referencia del documento; título y **texto congelado** (cifrado); huella SHA-256 de un
manifiesto canónico (empresa, firmante, documento, texto, huella del trazo, número único); trazo (solo coordenadas, **sin
presión, velocidad ni tiempos**, para no capturar biométricos); método y nivel; con llave: copia de la llave pública y la
respuesta completa (para volver a verificar aunque la llave se revoque o borre); con tableta: id del gafete; hora UTC.
Sin dirección IP **(mi decisión)**.

- **El reto que firma la llave es la huella del manifiesto.** Hace falta un método nuevo en `WorkerAccess` que lo haga en
  línea (un solo uso, 60 s, llave no revocada, persona activa), y su equivalente para las llaves de las cuentas **(por verificar: que la librería de llaves de las cuentas acepte un
reto armado por nosotros)**. Una cuenta
  sin llave crea una antes de firmar; la contraseña no basta.
- Solo inserción (trigger de Postgres, con la exención de la empresa demo). Id UUID v4. Sin purga.
- Si el documento cambia, el acta no se toca: el módulo marca su acuse como vencido y pide otra (como hace hoy el
  contrato).
- La semana confirmada deja un acta cada vez que se contesta, así la respuesta anterior no se pierde.

## 9. Hoja de evidencia y verificación

- «Acta de firma» imprimible desde el texto congelado: documento, trazo, nombre, fecha en hora de México, método y nivel,
  huella, folio y QR. Se imprime con el navegador, como el resto.
- Los expedientes para inspección (NOM-035, difusión, teletrabajo, Ley Silla) listan las actas en lugar de líneas en
  blanco cuando existen.
- El QR abre una página pública con un código aleatorio **(mi decisión)**: empresa, tipo de documento, fecha, método,
  huella, si la firma verifica, y el nombre abreviado («J. P. R.»). Nunca el texto ni el trazo. `noindex`, con límite de
  intentos, y en la lista pública de `RouteSecurityTest` con su razón.

**Marca compartida.** Las pantallas de firma, la tableta, el acta y la página de verificación siguen la marca de la empresa
como el resto del sistema: su logo (`CompanyMark`; sin logo, iniciales y nombre; en oscuro, su logo oscuro o placa
blanca), su acento (`BrandPalette`) y Humetría solo como sello «hecho con humetría». En la página pública el sello enlaza;
en la tableta y el portal que firma va como imagen. El acta impresa sigue «Documentos impresos» (`x-print.document`).
El logo y el color **no entran** en la huella: cambiar la marca no cambia lo firmado, y el acta se imprime con la marca
vigente **(mi decisión)**.

## 10. Tableta del centro

Solo conexión, solo en una pantalla ya emparejada **(decidido: solo para empresas con Asistencia, con las mismas
pantallas, gafetes y el mismo permiso de marcar; ofrecerla sin Asistencia es un trabajo mucho mayor)**. Gafete + PIN (`WorkerAccess\Contracts\WorkerBadges`) → «Documentos por
firmar» → leer → trazar → confirmar con PIN otra vez. Se cierra sola a los 60 s sin uso **(mi decisión)** y nunca muestra
documentos a quien no se identificó. `Attendance` expone por contrato cuál pantalla está emparejada; la firma la maneja
`Signatures`.

## 11. Acuerdo de uso de firma electrónica

**(decidido) Fuera de este PR.** Idea para después, cuando un abogado dé el texto: una hoja que la persona firma a mano una
vez al ingresar aceptando firmar en digital; RH sube el escaneo; opcional, y el acta diría si existe.

## 12. Reglas del repo que aplican

- Módulos solo por `Contracts`/`Events`/`Data`; cada módulo entrega a `Signatures` su documento ya armado y guarda solo el
  id del acta. `arch()`: `Responses`, `Engagement`, `Campaigns`, `Surveys` y `Complaints` no pueden usar `Signatures`.
- Tenant, 404 entre empresas; listas paginadas; textos es-MX; sin dependencias nuevas (dibujo con `canvas` o SVG nativo,
  QR con `bacon/bacon-qr-code`, ya instalado).
- Logs `signatures.recorded` y consulta/exportación en bitácora; trazo, respuesta de la llave y texto en
  `RedactSensitiveData`. Pantallas de firma fuera de la grabación de PostHog (`UNRECORDED`).
- Humi recibe conteos (pendientes y firmadas por módulo y nivel), sin personas.
- Criterios a actualizar: reclutamiento C-16 (el reto sí llevará la huella; la firma válida sigue en papel), jornada 5.x,
  y los de difusión, teletrabajo, Ley Silla y vacaciones que nombran el acuse.
- Pruebas obligatorias: una firma sobre otra huella se rechaza; el acta no se puede modificar; sigue verificando con la
  llave revocada; empresa A no ve actas de B; la página pública no expone texto, trazo ni nombre completo; el celular
  firma de punta a punta (browser); la tableta se cierra sola.

## 13. Queda para quien construya

Formato exacto del manifiesto y del trazo, nombres de tablas y rutas, componente de dibujo, orden de los commits.

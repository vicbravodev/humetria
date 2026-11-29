# Dominio propio para la página de empleos: investigación

*   **Fecha:** 2026-11-28
*   **Estado:** investigación para decidir. No hay código de la app. No se tocó Cloudflare ni Dokploy.
*   **Para:** Victor (dueño).
*   **Antecede a:** el PR del dominio propio, que va después del PR de Reclutamiento
    (`claude/recruitment-module-research-e111d5`, §11 de `docs/superpowers/specs/2026-11-26-recruitment-design.md`).

## 0. Resumen en cinco líneas

1. **Recomendación: Cloudflare for SaaS (Custom Hostnames)** sobre la zona `humetria.com.mx`. La zona ya está en Cloudflare
   y el sitio ya pasa por su proxy, así que no se mueve nada de la infraestructura.
2. **Costo:** 100 dominios incluidos y US$0.10 al mes por cada dominio extra, en los planes Free, Pro y Business.
   Para 10 empresas son US$0, para 100 son US$0 y para 1,000 son unos US$90 al mes.
3. **La empresa crea un solo registro:** `CNAME empleos → dominios.humetria.com.mx`. Cloudflare valida y emite el
   certificado solo, y lo renueva solo mientras ese registro exista.
4. **En la app no basta con cambiar el middleware:** también cambian las URLs (canónica, `JobPosting`, anuncio, Indexing
   API), la CSP de las imágenes, `IndexablePages`/`SsrPages`, `robots.txt`/sitemap y una barrera para que el dominio de la
   empresa no sirva nada más que empleos. La sección 4 lo detalla.
5. **Antes de construir hay que probar con un dominio real** el TLS entre Cloudflare y Traefik (sección 3.3). Es lo único
   que no se pudo confirmar en la documentación.

Las preguntas que Victor debe responder están en la **sección 8**.

---

## 1. Cloudflare for SaaS (Custom Hostnames)

### 1.1 Precio y plan

| | Free / Pro / Business | Enterprise |
|---|---|---|
| Dominios incluidos | 100 | a convenir |
| Precio por dominio extra | US$0.10 al mes | a convenir |
| Máximo de dominios | 50,000 | sin tope (hablar con ventas arriba de 50,000) |
| Origen propio por dominio (`custom_origin_server`) | Sí | Sí |
| Apex (`acerosdelnorte.com` sin subdominio, con registro A) | **No** | Complemento pagado |
| Dominios comodín (`*.acerosdelnorte.com`), CA elegible, certificados propios | No | Sí |

Fuente: [Plans](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/plans/).

Notas:

- La página no dice la moneda; en Cloudflare todo se cobra en dólares (supuesto, sin cita).
- No se sabe en qué plan está hoy la zona `humetria.com.mx`. Por lo que hay en la memoria del proyecto (la regla de
  redirección de `www` se hizo con una plantilla), parece Free. Cualquiera de los tres sirve.
- La página del producto en cloudflare.com respondió 404 el 2026-11-28; los datos salen de la documentación para
  desarrolladores.
- Activarlo en el panel pide un método de pago en la cuenta, aunque no se pase de 100 (supuesto: no se confirmó en la
  documentación leída). **No se activó nada.**

### 1.2 Certificado: emisión y renovación

- Cada dominio recibe **dos certificados**: ECDSA P-256 (principal) y RSA 2048 (respaldo).
  [Getting started](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/start/getting-started/)
- **Validez de 90 días; se renuevan desde 30 días antes de vencer.**
  [Renew certificates](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/security/certificate-management/issue-and-validate/renew-certificates/)
- **Validación por HTTP (la que usaríamos):** basta con que el cliente cree el CNAME; Cloudflare sirve el token de la CA
  desde su borde. Si el CNAME no está, la CA no puede leer el token.
  [HTTP validation](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/security/certificate-management/issue-and-validate/validate-certificates/http/)
- Alternativa por TXT (`_acme-challenge.<dominio>`), obligatoria para comodines.
  [TXT validation](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/security/certificate-management/issue-and-validate/validate-certificates/txt/)
- **Renovación automática por HTTP** solo si: no es comodín, el dominio está activo, **apunta al proveedor** y pasa por el
  proxy de Cloudflare. Es decir: mientras el CNAME exista, no hay nada que hacer.
  [Renew certificates](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/security/certificate-management/issue-and-validate/renew-certificates/)
- La CA por omisión no la dice ninguna página leída. La API acepta `digicert`, `google`, `lets_encrypt` y `ssl_com`, pero
  elegirla es solo de Enterprise.
  [Create Custom Hostname](https://developers.cloudflare.com/api/resources/custom_hostnames/methods/create/)
- Cloudflare avisa por **webhook** (Notifications) cuando la validación, la emisión, el despliegue o la renovación del
  certificado salen bien o mal (`ssl.custom_hostname_certificate.validation.succeeded`, `…renewal.failed`, etc.). No hay
  evento para el cambio de estado del dominio en sí (activo → movido).
  [Webhook definitions](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/security/certificate-management/webhook-definitions/)

### 1.3 Qué crea el cliente en su DNS y cuánto tarda

**Del lado de Humetria (una sola vez):**

1. Un registro **proxied** en la zona, el «fallback origin»: por ejemplo `origen-empleos.humetria.com.mx` → IP del VPS
   (A, naranja). Tiene que ir por el proxy.
   [Getting started](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/start/getting-started/)
2. Un destino para los clientes (opcional, recomendado): `dominios.humetria.com.mx CNAME origen-empleos.humetria.com.mx`.
   Así, si un día cambia el origen, los clientes no tocan nada.

**Del lado de la empresa (Aceros del Norte):**

| Tipo | Nombre | Valor |
|---|---|---|
| CNAME | `empleos` | `dominios.humetria.com.mx` |

- **Solo subdominios.** Un registro A en el apex (`acerosdelnorte.com`) «no es una configuración soportada» fuera de
  Enterprise. [Getting started](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/start/getting-started/)
- **Verificación de propiedad**, tres caminos:
  - *Pre-validación por TXT*: `_cf-custom-hostname.empleos.acerosdelnorte.com` con un valor que da la API; se borra al
    activarse.
    [Pre-validation](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/domain-support/hostname-validation/pre-validation/)
  - *Pre-validación por HTTP*: un token en `/.well-known/cf-custom-hostname-challenge/<id>` (lo serviría la app).
  - *Validación en tiempo real*: Cloudflare valida cuando ve el CNAME. Es la única que funciona si la empresa **también usa
    Cloudflare** con el registro en naranja (caso «O2O»).
    [Real-time validation](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/domain-support/hostname-validation/realtime-validation/),
    [How it works (O2O)](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/saas-customers/how-it-works/)
- **Tiempo:** «después de unos minutos» el estado pasa a Activo. Ninguna página da una cifra más precisa; en la práctica
  depende de la propagación del DNS del cliente (su TTL).
- **Dos estados independientes:** `status` (el dominio) y `ssl.status` (el certificado). Listo para producción = los dos en
  `active` y el DNS apuntando al destino.
  [Validation status](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/domain-support/hostname-validation/validation-status/)
- **Si la empresa borra el CNAME:** el dominio pasa a **Moved**; tras **7 días** en Moved pasa a **Deleted**. Si lo vuelve a
  crear, un `PATCH` lo regresa a Pending.
  [Remove custom hostnames](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/domain-support/remove-custom-hostnames/)
- **Si la empresa usa otro CDN** que oculta sus registros, la validación falla.
  [Hostname validation](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/domain-support/hostname-validation/)

### 1.4 API

Todas bajo `https://api.cloudflare.com/client/v4`, con un token de API con permiso **«SSL and Certificates Write»** sobre la
zona. [Custom hostnames](https://developers.cloudflare.com/api/resources/custom_hostnames/),
[Create](https://developers.cloudflare.com/api/resources/custom_hostnames/methods/create/)

| Acción | Llamada |
|---|---|
| Crear | `POST /zones/{zone_id}/custom_hostnames` con `{"hostname": "empleos.acerosdelnorte.com", "ssl": {"method": "http", "type": "dv"}}` |
| Consultar | `GET /zones/{zone_id}/custom_hostnames/{id}` → `status`, `ssl.status`, `verification_errors`, `ownership_verification` |
| Listar | `GET /zones/{zone_id}/custom_hostnames` (el filtro por `hostname` no se confirmó: no se leyó la página del método) |
| Volver a validar | `PATCH /zones/{zone_id}/custom_hostnames/{id}` con el mismo `ssl` |
| Borrar | `DELETE /zones/{zone_id}/custom_hostnames/{id}` (borra también sus certificados) |
| Fallback origin | `PUT …/custom_hostnames/fallback_origin` (ruta exacta no confirmada; se configura una vez y cambiarlo «no interrumpe») |

Detalles que importan al construir:

- La respuesta del `POST` puede venir sin los registros de validación; hay que pedir el `GET` un poco después.
- Los límites de peticiones de esta API no los dice ninguna página leída.
- En la app va detrás de un contrato (`CustomHostnames`) con su fake, como pide `CLAUDE.md` para proveedores externos.

### 1.5 Límites

- 50,000 dominios fuera de Enterprise; sin comodines; sin apex.
- No se puede dar de alta un dominio igual al de la zona (`humetria.com.mx`).
- Varios proveedores SaaS pueden tener el mismo dominio dado de alta; el tráfico va a quien apunte el CNAME.
- O2O (la empresa en Cloudflare con el registro en naranja): funciona, pero sin pre-validación (solo tiempo real), solo con
  CNAME y sin reescritura de SNI. La petición llega con la cabecera `cf-connecting-o2o: 1`.
- Al origen le llega **`Host: empleos.acerosdelnorte.com`** por omisión: así es como la app sabe de qué empresa se trata.
  [Custom origin](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/start/advanced-settings/custom-origin/)

---

## 2. Alternativas

### 2.1 Por qué no basta con «apunta tu CNAME a nosotros» sin Cloudflare for SaaS

Nuestro sitio está en naranja en Cloudflare. Un dominio ajeno que hace CNAME a un registro naranja de otra cuenta recibe
**error 1014** («CNAME Cross-User Banned») si la empresa también usa Cloudflare, o **error 1001** si no lo usa; la salida que
da Cloudflare en los dos casos es usar Cloudflare for SaaS.
[Error 1014](https://developers.cloudflare.com/support/troubleshooting/http-status-codes/cloudflare-1xxx-errors/error-1014/),
[Error 1001](https://developers.cloudflare.com/support/troubleshooting/http-status-codes/cloudflare-1xxx-errors/error-1001/)

Toda alternativa propia exige entonces que la empresa apunte **directo a la IP del VPS** (registro gris), lo que expone la IP
del origen y deja esos dominios sin la protección de Cloudflare.

### 2.2 Traefik con ACME HTTP-01 por dominio (lo que ya tiene Dokploy)

- Traefik pide certificados para los dominios que ve en sus routers (`Host(...)`); **no emite bajo demanda** para dominios
  desconocidos.
  [Traefik ACME](https://doc.traefik.io/traefik/reference/install-configuration/tls/certificate-resolvers/acme/#domain-definition)
- HTTP-01 exige que Let's Encrypt llegue a Traefik por el puerto 80 y que el dominio tenga A/AAAA hacia Traefik.
- La documentación advierte que para dominios nuevos Traefik usa su certificado por omisión «hasta que se reinicia» (misma
  página, sección Fallback).
- En Dokploy, los dominios de un servicio Docker Compose (el nuestro) van como etiquetas y **cada cambio exige redesplegar**;
  solo las «Applications» recargan en caliente.
  [Dokploy Domains](https://docs.dokploy.com/docs/core/domains)
- Dokploy tiene una API REST (`x-api-key`, Swagger en el panel), pero no se confirmó un `domain.create` usable para esto.
  [Dokploy API](https://docs.dokploy.com/docs/api)
- Límites de Let's Encrypt: 50 certificados nuevos por dominio registrado cada 7 días, 300 pedidos por cuenta cada 3 horas,
  5 fallos de validación por dominio por hora; las renovaciones con ARI están exentas.
  [Let's Encrypt rate limits](https://letsencrypt.org/docs/rate-limits/)

**Veredicto:** cada empresa nueva = un redespliegue de producción, IP expuesta, sin estado de verificación que mostrarle a RH.
Descartado.

### 2.3 Caddy On-Demand TLS

- Caddy emite el certificado en el primer saludo TLS, después de preguntar a un endpoint nuestro (`ask?domain=…`) si el
  dominio está autorizado; debe estar «habilitado y restringido» para evitar abuso.
  [Automatic HTTPS: on-demand](https://caddyserver.com/docs/automatic-https#on-demand-tls),
  [Global options: on_demand_tls](https://caddyserver.com/docs/caddyfile/options#on-demand-tls)
- Renueva solo (unos 30 días antes), guarda certificados en disco persistente, reintenta con Let's Encrypt y ZeroSSL.
- **Problema con nuestra infraestructura:** Dokploy ya ocupa los puertos 80/443 con Traefik. Caddy tendría que ir en otra IP o
  delante de Traefik, fuera de lo que administra Dokploy. Y sigue exigiendo registro gris a la IP del VPS.

**Veredicto:** buena tecnología, mala pieza para un VPS gestionado por Dokploy. Descartado salvo que algún día se deje Cloudflare.

### 2.4 Servicios administrados: Approximated y SaaS Custom Domains

| | Approximated | SaaS Custom Domains |
|---|---|---|
| Precio | US$0.25 por dominio al mes, **mínimo US$50 al mes** bajo 200 dominios; descuento por volumen hasta 40 %; 400 GB incluidos y luego US$0.05/GB | US$29 al mes por 100 dominios; descuentos hasta 50 % |
| Qué crea la empresa | A a la IP de su clúster, o CNAME a un nombre nuestro | CNAME/A hacia ellos |
| Host al origen | Se conserva con `keep_host`, o llega en `apx-incoming-host` | — |
| API | `POST /api/vhosts`, consulta, borrado, webhooks, estado `ACTIVE_SSL` | API REST y webhooks |
| Fuente | [Pricing](https://approximated.app/pricing/), [Docs](https://approximated.app/docs/) | [Sitio](https://www.saascustomdomains.com/) |

**Veredicto:** funcionan, pero meten un tercer proveedor más en el camino de cada visita, cuestan más que Cloudflare for SaaS
en todos los tamaños y su clúster llegaría a nuestro Cloudflare como cualquier otro cliente (habría que resolver el mismo
problema de la sección 2.1 apuntándolo a un registro gris).

### 2.5 Comparación

| | Cloudflare for SaaS | Traefik/Dokploy | Caddy | Approximated | SaaS Custom Domains |
|---|---|---|---|---|---|
| 10 empresas / mes | US$0 | US$0 | US$0 | US$50 | US$29 |
| 100 empresas / mes | US$0 | US$0 | US$0 | US$50 | US$29 |
| 1,000 empresas / mes | ≈ US$90 | US$0 | US$0 | ≈ US$240 + tráfico | ≈ US$145–290 |
| Alta de una empresa | 1 llamada a la API | redesplegar producción | 1 fila en la base | 1 llamada a la API | 1 llamada a la API |
| Estado para RH | Sí, por API y webhook | No | Solo «hay certificado o no» | Sí | Sí |
| IP del VPS expuesta | No | Sí | Sí | No | No |
| WAF/DDoS de Cloudflare en el dominio | Sí | No | No | Parcial | Parcial |
| Encaja con Dokploy/Traefik hoy | Sí (un router más) | Sí, a mano | No (puertos 80/443) | Sí | Sí |
| Proveedor nuevo | No (Cloudflare ya está) | No | No | Sí | Sí |

Cálculo de 1,000 en Cloudflare: (1,000 − 100) × US$0.10 = US$90. Approximated: 1,000 × 0.25 = US$250 − 4 % = US$240.

---

## 3. Qué cambia en Traefik/Dokploy

### 3.1 DNS de `humetria.com.mx` (una vez)

- `origen-empleos` A → IP del VPS, **naranja** (fallback origin).
- `dominios` CNAME → `origen-empleos.humetria.com.mx`, naranja (el destino que se da a las empresas).
- En Cloudflare for SaaS, fijar `origen-empleos.humetria.com.mx` como fallback origin.

Los nombres son propuesta (pregunta 9).

### 3.2 Un router de Traefik que acepte cualquier dominio hacia `web`

Hoy Traefik solo tiene el router que Dokploy genera para `APP_URL`. A un `Host` desconocido le responde 404 (así pasó con
`www` el 2026-11-14). Hace falta un router «atrapa-todo» de **prioridad mínima**, para que el de `humetria.com.mx` siga
ganando. **Boceto, sin confirmar contra la documentación de enrutamiento de Traefik v3** (se valida en la prueba de 3.3):

```yaml
# compose.production.yaml, servicio web (etiquetas adicionales a las que pone Dokploy)
labels:
    - traefik.enable=true
    - traefik.http.routers.humetria-careers-domains.rule=HostRegexp(`^.+$`)
    - traefik.http.routers.humetria-careers-domains.priority=1
    - traefik.http.routers.humetria-careers-domains.entrypoints=websecure
    - traefik.http.routers.humetria-careers-domains.tls=true   # sin certresolver: no pide certificados a Let's Encrypt
    - traefik.http.routers.humetria-careers-domains.service=humetria-web
    - traefik.http.services.humetria-web.loadbalancer.server.port=8080
```

- Sin `certresolver`: el certificado de cara al público lo pone Cloudflare; Traefik no debe intentar Let's Encrypt por cada
  dominio ajeno.
- Como es un servicio Docker Compose, este cambio exige **un redespliegue, una sola vez**. Después, dar de alta empresas no
  toca Traefik.
- El atrapa-todo también contesta a quien llegue directo a la IP con cualquier `Host`. La app debe responder 404 a todo
  dominio que no esté verificado (sección 4.1). Recomendable además que el VPS acepte 80/443 **solo desde las IPs de
  Cloudflare** (a verificar si ya es así; pregunta V2).

### 3.3 TLS entre Cloudflare y Traefik — **probar antes de construir**

Cuando Cloudflare va al origen por `empleos.acerosdelnorte.com`, Traefik no tiene certificado para ese nombre y presentará el
suyo por omisión (autofirmado). Qué hace Cloudflare con eso depende del **modo SSL de la zona**, que no se conoce:

- **Full:** acepta el certificado autofirmado. Funciona.
- **Full (strict):** lo rechaza (error 526). La documentación advierte que sin reescritura de SNI el `Host` y el SNI no
  coinciden y el modo estricto no funciona.
  [Custom origin](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/start/advanced-settings/custom-origin/)

Opciones si la zona está en Full (strict): una *Configuration Rule* que ponga **Full** solo para peticiones cuyo host no sea
`humetria.com.mx` (supuesto: no se leyó la página de Configuration Rules), o un certificado de origen de Cloudflare
instalado en Traefik para `origen-empleos.humetria.com.mx` (supuesto: no se confirmó contra qué nombre valida Cloudflare en
este caso).

**Prueba propuesta (requiere tu aprobación; no se hizo):** activar Cloudflare for SaaS, dar de alta un subdominio de un
dominio tuyo que no sea `humetria.com.mx`, desplegar el router de 3.2 y comprobar con `curl -sI https://…` que llega a
`web` con el `Host` correcto. Una tarde de trabajo; costo US$0.

---

## 4. Qué cambia en la app

El comentario de `routes/recruitment-public.php` dice que el dominio propio solo mueve `ResolveCareersTenant` del slug al
host. Leyendo la rama de Reclutamiento, **cambia más que eso**:

### 4.1 Resolver la empresa por host

- **Datos nuevos** (módulo Recruitment, con `tenant_id` y `BelongsToCurrentTenant`): `careers_domains` con `hostname`
  (`unique`, en minúsculas y punycode), `provider_id` (el id de Cloudflare), `status`, `ssl_status`, `verified_at`,
  `last_checked_at`, `lost_at`. Un dominio por empresa (pregunta 7).
- **Rutas:** en el dominio propio la dirección es corta: `empleos.acerosdelnorte.com/` (lista) y
  `empleos.acerosdelnorte.com/{vacante}` (pregunta 3). Van en un grupo con `Route::domain('{careersHost}')` cuyo patrón excluya
  el host de `APP_URL`, registrado **antes** que la landing: sin eso, `/` choca con `home`.
- **`ResolveCareersTenant`** lee `careersHost`, busca un dominio en estado activo y entra a la empresa; si no hay, **404**
  (igual que un slug que no existe). Nunca resuelve por un dominio pendiente o perdido.
- **Barrera:** el dominio de la empresa sirve **solo** empleos. `empleos.acerosdelnorte.com/admin/login` y cualquier otra ruta
  deben dar 404: si no, el panel, las cookies de sesión y el portal de la persona quedarían bajo un dominio que controla otro.
  Un middleware global que rechace todo host ajeno fuera del grupo de empleos, con su test en `RouteSecurityTest`.
- `TRUSTED_PROXIES=*` sigue bien: el `Host` lo pone Cloudflare y la app solo confía en los dominios de su tabla.

### 4.2 URLs: canónica, `JobPosting`, anuncio e Indexing API

Hoy `PublicVacancies::url()` y `boardUrl()` usan `route('careers.show', [slug, vacante])`. Esa URL alimenta la canónica
(`CareersSeo`), el `url` del `JobPosting` (`JobPostingSchema`), el texto del anuncio (`JobAd`, «Postúlese en: …») y el aviso a
Google (`GoogleJobIndex`). Con dominio propio:

- La URL se construye **por empresa, de forma explícita**: `https://empleos.acerosdelnorte.com/soldador` si el dominio está
  activo, `https://humetria.com.mx/empleos/aceros-del-norte/soldador` si no. Nunca con `route()` a secas: algunos de estos
  usos corren en colas, sin petición, y `route()` tomaría `APP_URL`.
- Google recomienda la redirección permanente como la señal más fuerte para cambiar la URL que muestra.
  [Consolidate duplicate URLs](https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls),
  [Redirects](https://developers.google.com/search/docs/crawling-indexing/301-redirects)
- La canónica en la propia página (autorreferente, absoluta) sigue igual.
- **Indexing API:** la cuenta de servicio de Humetria tiene que ser **propietaria en Search Console** de la propiedad del
  dominio de la empresa. [Indexing API prereqs](https://developers.google.com/search/apis/indexing-api/v3/prereqs)
  - Por `empleos.acerosdelnorte.com` haría falta una propiedad nueva. Como la app sirve la raíz de ese dominio, en principio
    podría verificarse como «prefijo de URL» con un archivo o una etiqueta `meta` servidos por la app, sin tocar el DNS
    de la empresa. [Site Verification API](https://developers.google.com/site-verification/v1/getting_started)
  - **No está confirmado** que la cuenta de servicio pueda verificarse sola por esa API. Si no puede, alguien de la empresa (o
    tú) tendría que verificar el dominio en Search Console y agregar la cuenta de servicio. Pregunta 6.
  - Mientras tanto, el sitemap y el rastreo normal de Google siguen funcionando; solo se pierde el aviso inmediato.

### 4.3 Redirecciones del slug al dominio propio

- Con el dominio **activo**: `humetria.com.mx/empleos/aceros-del-norte/soldador` → **301** →
  `empleos.acerosdelnorte.com/soldador`. Así los enlaces viejos (WhatsApp, Google) siguen sirviendo (pregunta 4).
- Con el dominio **perdido** (Moved): se deja de redirigir en ese momento y la página vuelve a servirse en el slug; si no,
  el 301 mandaría a los candidatos a un dominio roto. Como un 301 queda guardado en los navegadores, conviene empezar con
  302 los primeros días después de activar y pasar a 301 cuando el dominio lleve una semana estable (supuesto razonable, no
  sale de una fuente).
- La lista del dominio propio con slug (`empleos.acerosdelnorte.com/empleos/aceros-del-norte`) no existe: 404.

### 4.4 CSP y cookies

- `SecurityHeaders` usa `'self'`, que en el dominio propio es `empleos.acerosdelnorte.com`. Los scripts y estilos del build se
  piden con ruta relativa, así que siguen saliendo de `'self'` (servidos por la misma app).
- **Imágenes:** `CareersImages::url()` (logo, portada, fotos) y `url('/og-v1.png')` devuelven direcciones absolutas en
  `humetria.com.mx`. Con `img-src 'self' data:` el navegador **las bloquearía** en el dominio propio. Dos salidas: agregar el
  origen de `APP_URL` a `img-src` solo en el grupo de empleos por dominio, o servirlas con ruta relativa. La primera es más
  simple.
- **Cookies:** el grupo ya va sin sesión, sin cookies cifradas y sin CSRF. En el dominio propio no debe salir ninguna cookie de
  Humetria; un test lo afirma. `HSTS` con `includeSubDomains` aplica solo a subdominios de `empleos.acerosdelnorte.com`, no a
  `acerosdelnorte.com`: no afecta a la empresa.
- Cuando llegue el **formulario de postulación** (aún no está en las rutas de la rama), `form-action 'self'` y la revisión de
  origen cruzado deben aceptar el dominio propio como mismo sitio. Revisarlo en ese momento.
- Sin PostHog en estas páginas, como hoy.

### 4.5 `IndexablePages`, `SsrPages`, `robots.txt` y sitemap

- `IndexablePages` y `SsrPages` van por **nombre de ruta**. Las rutas nuevas (`careers.domain.index`, `careers.domain.show`)
  entran en las dos listas, con sus tests.
- `robots.txt` y el sitemap hoy son los de `humetria.com.mx`. En el dominio propio, `/robots.txt` debe salir de la app con
  `Sitemap: https://empleos.acerosdelnorte.com/sitemap.xml`, y ese sitemap lista solo las vacantes de esa empresa.
- Mientras el dominio esté activo, el sitemap de `humetria.com.mx` deja fuera las vacantes de esa empresa (las URLs
  canónicas del sitemap deben ser las canónicas de cada vacante).
  [JobPosting](https://developers.google.com/search/docs/appearance/structured-data/job-posting)

### 4.6 Riesgo de dominio colgado

Si Aceros del Norte se va y deja el CNAME, cualquier otra empresa de Humetria podría dar de alta
`empleos.acerosdelnorte.com` y Cloudflare lo validaría en tiempo real. La pre-validación por TXT de Cloudflare lo evitaría,
pero **no funciona en O2O**. Propuesta: nuestra propia prueba antes de dar de alta en Cloudflare — un TXT
`_humetria.empleos.acerosdelnorte.com` con un token por empresa, comprobado con `dns_get_record` — y al dar de baja una
empresa, borrar su dominio de Cloudflare y de la tabla el mismo día.

### 4.7 Humi, diseño y operación

- **Humi:** el lector de Reclutamiento cuenta si la empresa tiene dominio propio y en qué estado («activo», «esperando DNS»,
  «se perdió el registro»). Sin datos de personas. Va en el mismo PR (`ModuleCoverageTest`).
- **Diseño:** la pantalla de RH (sección 5) es pantalla nueva: primero el diseño en Claude Design, aprobado.
- **Configuración nueva:** `CLOUDFLARE_SAAS_ZONE_ID`, `CLOUDFLARE_SAAS_API_TOKEN`, `CAREERS_DOMAIN_TARGET`
  (`dominios.humetria.com.mx`) en `config/` y `.env.example`, sin secretos.
- **Webhook** de Notifications de Cloudflare a una ruta nueva, autenticada por su secreto (como los de Meta y Resend en
  `messaging.php`), y un job programado que consulte los dominios pendientes o activos (lo que el webhook no avisa: activo →
  movido). Logs `recruitment.domain_connected`, `recruitment.domain_lost`, etc.
- **Manual:** `docs/operations/custom-domains.md` con el alta de la zona y la prueba de 3.3.

---

## 5. La pantalla para RH

En **Reclutamiento → Ajustes → Página de empleos**, una tarjeta «Dominio propio». Solo el dueño o RH con permiso de
configuración (pregunta 5 para el plan).

**Paso 1 — escribir el dominio.** Campo `empleos.acerosdelnorte.com`. Se rechaza el apex (`acerosdelnorte.com`), cualquier
`*.humetria.com.mx`, y un dominio que ya use otra empresa.

**Paso 2 — crear los registros.** La pantalla muestra una tabla para copiar, con botón de copiar en cada valor:

| Tipo | Nombre | Valor | Para qué |
|---|---|---|---|
| TXT | `_humetria.empleos` | `hm-verify-3f9c…` | Prueba que el dominio es de ustedes |
| CNAME | `empleos` | `dominios.humetria.com.mx` | Lleva a los candidatos a su página |

Con una nota: «Si su DNS está en Cloudflare, puede dejar el CNAME en naranja o en gris». Y un enlace a una guía corta para
GoDaddy, Cloudflare y Google Domains/Squarespace (los más comunes en México; a confirmar).

**Estado** (un chip de estado del design system, como el del encabezado de una campaña):

| Estado en pantalla | Cuándo | Qué ve RH |
|---|---|---|
| Esperando los registros | Aún no vemos el TXT o el CNAME | Cuál falta, y el botón «Comprobar ahora» |
| Verificando | Cloudflare valida o emite el certificado | «Suele tardar unos minutos» |
| Activo | `status` y `ssl.status` en `active` | La dirección con enlace, y «Sus vacantes ya se anuncian en este dominio» |
| Se perdió el registro | Cloudflare lo marca Moved | «Sus vacantes volvieron a `humetria.com.mx/empleos/…` mientras lo arregla. Tiene 7 días antes de que haya que conectarlo de nuevo.» |
| Bloqueado | Cloudflare lo bloqueó por abuso | «Escríbanos a soporte» |

**Qué pasa si RH borra el CNAME:** a los pocos minutos Cloudflare deja de servir el dominio (los candidatos ven un error de
DNS: eso no lo podemos evitar). La app lo detecta en la siguiente consulta, deja de redirigir el slug, vuelve a anunciar las
vacantes en `humetria.com.mx`, manda un correo al dueño y a RH, y muestra «Se perdió el registro». Si lo vuelve a crear dentro
de 7 días, «Comprobar ahora» lo reactiva; pasados 7 días Cloudflare lo borra y hay que conectarlo otra vez (pregunta 8).

**Quitar el dominio:** botón «Desconectar dominio» con confirmación. Borra el dominio de Cloudflare y vuelve al slug.

---

## 6. Recomendación

**Cloudflare for SaaS, con validación HTTP en tiempo real más nuestro TXT propio, solo subdominios, un dominio por empresa,
y 301 del slug al dominio propio mientras esté activo.**

Por qué:

- Es la única opción que no cambia la infraestructura: la zona ya está en Cloudflare, el sitio ya va por su proxy, y Traefik
  solo necesita un router más, una vez.
- Es la más barata en todos los tamaños y la que da a RH un estado claro, por API y webhook.
- La IP del VPS sigue escondida y los dominios de las empresas quedan bajo el mismo WAF y DDoS que `humetria.com.mx`.

### Costo mensual estimado

| Empresas con dominio propio | Cloudflare for SaaS | Nota |
|---|---|---|
| 10 | **US$0** | dentro de los 100 incluidos |
| 100 | **US$0** | dentro de los 100 incluidos |
| 1,000 | **≈ US$90** | 900 extra × US$0.10 |

Más el plan de la zona si algún día se sube a Pro (no hace falta para esto).

### Riesgos

1. **TLS del origen sin confirmar** (sección 3.3). Mitigación: la prueba con un dominio antes de escribir código.
2. **Indexing API por dominio** (4.2): puede exigir que cada empresa verifique su dominio en Search Console. Mitigación:
   probar la verificación por archivo; si no, depender del sitemap.
3. **Dominio colgado** cuando una empresa se va (4.6). Mitigación: TXT propio y baja inmediata.
4. **El dominio propio sirviendo más que empleos** (4.1). Mitigación: barrera global con test.
5. **Dependencia de Cloudflare:** si se quiere dejar Cloudflare, todas las empresas tendrían que cambiar su CNAME.
   Mitigación: el destino `dominios.humetria.com.mx` es nuestro; lo que cambia es a dónde apunta él (salvo O2O).
6. **Precio:** US$0.10 sale de la documentación del 2026-11-28; Cloudflare puede cambiarlo. Verificar al activarlo.
7. **Apex no soportado:** una empresa que quiera `acerosdelnorte.com/empleos` no puede. Solo subdominio.

---

## 7. Lo que no se pudo confirmar en las fuentes

- Qué certificado presenta Traefik a un host desconocido y el modo SSL de la zona (3.3).
- La regla `HostRegexp` atrapa-todo con prioridad mínima en Traefik v3 (3.2): boceto.
- El `domain.create` de la API de Dokploy (no se necesita con la recomendación).
- La ruta exacta del endpoint de fallback origin, el filtro por `hostname` del listado, los límites de peticiones y la CA por
  omisión de Cloudflare for SaaS.
- Si la cuenta de servicio de Google puede verificar sola un dominio por la Site Verification API.
- Si la canónica entre dominios distintos basta sin redirección (las páginas leídas no lo tratan; por eso se recomienda 301).
- Que activar Cloudflare for SaaS en Free pida método de pago.

---

## 8. Preguntas para Victor

1. **¿Apruebas activar Cloudflare for SaaS en la zona `humetria.com.mx`?** Gratis hasta 100 dominios, luego US$0.10 al mes por
   dominio. *Ejemplo: con 150 empresas conectadas pagarías US$5 al mes.* Recomendado: **sí**.
2. **¿Apruebas la prueba de la sección 3.3 antes de construir?** Activar el servicio, un subdominio de un dominio tuyo y el
   router de Traefik en producción, con un redespliegue. *Ejemplo: `empleos.delapengineering.com` mostrando una vacante de la
   empresa demo.* Recomendado: **sí**, y que la hagas tú o me des acceso para hacerla contigo.
3. **¿Qué dirección quieres en el dominio propio?** (a) corta: `empleos.acerosdelnorte.com/soldador`; (b) igual que hoy:
   `empleos.acerosdelnorte.com/empleos/aceros-del-norte/soldador`. Recomendado: **(a)**.
4. **¿El slug redirige al dominio propio?** (a) sí, 301 mientras esté activo (los enlaces viejos llevan al dominio de la
   empresa); (b) no, las dos direcciones viven y la canónica apunta al dominio propio. *Ejemplo con (a): el enlace que RH
   mandó por WhatsApp el lunes abre `empleos.acerosdelnorte.com` el martes.* Recomendado: **(a)**.
5. **¿En qué plan va el dominio propio?** (a) en todos los que tienen Reclutamiento; (b) solo en el plan más alto, como el
   inicio de sesión con el proveedor de la empresa (SSO, plan Integral). *Ejemplo con (b): una empresa en un plan menor ve la
   tarjeta con «Disponible en el plan Integral».* Recomendado: **(b)**, por el costo por dominio y porque es una función de
   marca.
6. **Si Google no deja que nuestra cuenta de servicio verifique sola el dominio, ¿qué hacemos?** (a) la pantalla le pide a RH
   que verifique su dominio en Search Console y agregue nuestra cuenta de servicio como propietaria (con guía); (b) no se
   avisa a Google por la Indexing API en dominios propios y se confía en el sitemap; (c) lo haces tú a mano por empresa.
   *Ejemplo con (b): una vacante nueva tarda días en vez de horas en salir en Google for Jobs.* Recomendado: **(b)** para
   empezar, (a) si una empresa lo pide.
7. **¿Cuántos dominios por empresa?** (a) uno; (b) varios (por ejemplo uno por marca o país). *Ejemplo con (b):
   `empleos.acerosdelnorte.com` y `trabajos.acerosmonterrey.com`, cada uno con todas las vacantes.* Recomendado: **(a)**.
8. **Si RH borra el registro, ¿a quién avisamos y cuánto esperamos?** Propuesta: correo al dueño y a RH en cuanto se detecta,
   las vacantes vuelven al slug de inmediato, y a los 7 días (cuando Cloudflare lo borra) otro correo diciendo que hay que
   conectarlo de nuevo. *Ejemplo: RH cambia de proveedor de DNS un viernes y olvida el CNAME; el lunes ya tiene el correo.*
   Recomendado: **así**.
9. **¿Qué nombres usamos en `humetria.com.mx`?** Propuesta: `dominios.humetria.com.mx` (el que ve la empresa) y
   `origen-empleos.humetria.com.mx` (interno). *Ejemplo: la empresa escribe `dominios.humetria.com.mx` en su CNAME.*
   Recomendado: **esos**.
10. **¿Se permite O2O sin nuestro TXT?** Es decir, ¿exigimos siempre el TXT `_humetria.…` (dos registros para la empresa) o
    solo el CNAME (uno, más fácil, con el riesgo de 4.6)? *Ejemplo: con TXT obligatorio, RH crea dos registros en vez de uno.*
    Recomendado: **TXT obligatorio**.

### Verificaciones que solo tú puedes hacer (sin decisión)

- **V1.** En qué plan está la zona y qué modo SSL tiene (Cloudflare → SSL/TLS → Overview).
- **V2.** Si el firewall del VPS ya acepta 80/443 solo desde las IPs de Cloudflare.
- **V3.** Que Cloudflare no pida tarjeta o, si la pide, que esté la cuenta correcta.

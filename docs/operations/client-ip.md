# La IP de la persona en producción (Cloudflare → Traefik → app)

Todos los límites «por dirección» (denuncias, postulaciones, encuestas, portal, Marcar, demo, SSO) y la constancia de IP al
aceptar una oferta leen `request()->ip()`. Si esa IP fuera la del borde de Cloudflare, una planta entera compartiría una sola
cubeta y un tercero podría bloquear el canal de denuncias para todos.

## Cómo se resuelve

1. **Traefik** (Dokploy) es el único que llega al contenedor: `TRUSTED_PROXIES=*` confía en quien llama (Traefik) para
   `X-Forwarded-For`, `X-Forwarded-Proto` y `X-Forwarded-Host`. Con eso `request()->ip()` es quien le habló a Traefik: el borde
   de Cloudflare.
2. **`App\Http\Middleware\TrustCloudflare`** (pila global, después de `TrustProxies`): si esa dirección está en los rangos de
   Cloudflare (`config/trustedproxy.php` → `cloudflare`) y trae `CF-Connecting-IP` con una IP válida, esa es la de la persona.
   Si no viene de Cloudflare (alguien que le pega directo al origen), el encabezado se ignora: nadie elige su IP.
3. Sin proxy confiable (`TRUSTED_PROXIES` vacío) vale lo mismo con la conexión directa: solo un borde de Cloudflare cambia la IP.

Lo fija `tests/Feature/TrustedProxiesTest.php`.

## Verificarlo en producción (2 minutos)

Las sesiones viven en Redis (`SESSION_DRIVER=redis`) y no guardan la IP, así que la prueba es por la conducta de los límites:

1. Desde tu teléfono con datos móviles (otra IP) y desde tu computadora, abre el seguimiento de denuncias y equivócate de clave
   varias veces en uno solo: el otro aparato no debe ver «Demasiados intentos».
2. Si los dos se bloquean juntos, la app ve la IP de Cloudflare: el dominio no manda `CF-Connecting-IP` o Traefik lo quita.
   Revisa que el registro DNS esté «Proxied» (nube naranja) y que Traefik no tenga un middleware de encabezados que lo borre.

## Mantenimiento

Cloudflare publica sus rangos en <https://www.cloudflare.com/ips> y casi nunca cambian. Si cambian, se actualiza la lista de
`config/trustedproxy.php` (con la fecha de lectura) en un PR; una IP nueva que falte solo hace que esas personas compartan la
cubeta del borde, nunca que alguien pueda elegir su IP.

Si algún día el sitio deja Cloudflare, no hay que tocar nada: sin bordes de Cloudflare el encabezado nunca se usa.

## Hosts que la app contesta

Fuera de local y de los tests, `bootstrap/app.php` (`trustHosts`) solo contesta el dominio de `APP_URL` y sus subdominios, más
`127.0.0.1` y `localhost` para el healthcheck del contenedor (`compose.production.yaml`). Un `Host` o `X-Forwarded-Host`
distinto recibe 400, así nunca arma enlaces con un dominio ajeno. Si algún día se agrega un dominio propio por empresa (página
de empleos), hay que sumarlo ahí.

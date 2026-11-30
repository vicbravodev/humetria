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

1. Desde tu computadora, sin VPN, anota tu IP pública: `curl -s https://ifconfig.me`.
2. Entra al panel (`/admin`) con tu cuenta. La sesión guarda la IP que vio la app (`SESSION_DRIVER=database`).
3. En la consola del contenedor de la app en Dokploy:

   ```bash
   php artisan tinker --execute="echo DB::table('sessions')->whereNotNull('user_id')->orderByDesc('last_activity')->value('ip_address');"
   ```

   Debe salir la IP del paso 1. (Si hay otras personas usando el panel, filtra por tu `user_id`.)
4. Prueba de cubetas: desde tu teléfono con datos móviles (otra IP) y desde tu computadora, abre el seguimiento de denuncias
   y equivócate de clave varias veces en uno solo: el otro aparato no debe ver «Demasiados intentos».
5. Si la IP sale de Cloudflare (empieza con `172.64.`, `104.16.`–`104.31.`, `162.158.`, `2606:4700:`…), el dominio no manda
   `CF-Connecting-IP` o Traefik lo quita: revisa que el registro DNS esté «Proxied» (nube naranja) y que Traefik no tenga un
   middleware de encabezados que lo borre.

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

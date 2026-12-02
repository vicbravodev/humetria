# Películas del landing (Remotion)

Humetría Motion Kit: las 11 películas del landing (nueve herramientas, el hero «Cómo funciona» y Humi) y la pieza de
Anonimato, todas narradas, en tema oscuro y claro, a 1920×1080 y 30 fps. Proyecto aparte de la app: su propio `package.json`,
`node_modules` y `tsconfig.json`. La raíz lo ignora (`vite.config.ts`, `.gitignore`).

El sistema (estándar visual, voz, receta de una pieza nueva, revisión de desbordes, trazabilidad e integración al landing)
está en `docs/MOTION-KIT.md`. Cada película vive en `src/presentations/<id>/` (`script.json`, `scenes.tsx`, `index.tsx`) y
se registra en `src/Root.tsx`; las piezas comunes están en `src/kit/`.

## Ver

```bash
cd video
npm install
npx remotion studio
```

## Volver a generar una película

```bash
cd video
npm run types:check
node scripts/qa-layout.mjs <Composición> <id> dark                  # obligatorio antes de renderizar
node scripts/render-film.mjs <Composición> <nombre> <fotograma>     # mp4, webm y póster, oscuro y claro, en out/films/
```

`<nombre>` es el nombre del archivo (`humetria-nom-035`); el tema claro sale como `humetria-nom-035-light.*` y el landing
elige según el tema. Las películas **no van al repositorio**: viven en el bucket público de R2, bajo `films/<n>/`, y la app
las pide a `FILMS_URL` (`config/app.php`). R2 responde rangos de bytes, así que los capítulos saltan sin ayuda de la app.

### Subirla a R2

Cada render va a una carpeta nueva (`films/<n+1>/`): así cada archivo se guarda en caché un año (`immutable`) y nunca hay
que purgar nada. Con [rclone](https://rclone.org) en un contenedor y el remoto `r2` de `docs/operations/storage.md` §4:

```bash
N=2   # la carpeta nueva: la de FILMS_URL más uno
R="docker run --rm -v $PWD/out/films:/films:ro -v $HOME/.config/rclone:/config/rclone rclone/rclone"
$R copy r2:humetria-public/films/$((N-1)) r2:humetria-public/films/$N     # copia, dentro de R2, lo que no cambió
$R copy /films r2:humetria-public/films/$N --header-upload "Cache-Control: public, max-age=31536000, immutable" --progress
```

Luego sube el número en el default de `films_url` (`config/app.php`) en un PR. La carpeta anterior se queda: la versión
desplegada la sigue usando hasta que entra el PR.

## Voz

`node scripts/voice-master.mjs <id> angie` masteriza las tomas crudas de `public/audio/<id>/angie/raw/` y anota sus duraciones;
`node scripts/chapters.mjs <id>` calcula dónde empieza cada capítulo (`voice/chapters.<id>.json`, que se copia a `timing` en
`resources/js/components/landing/landing-tools.ts`).

## Decisiones
- **Remotion**: ya está en el repo, es React y es determinista.
- **Sin zod**: la validación es `kit/schema.ts#validate` (cero dependencias; la regla del proyecto exige aprobar las nuevas).
- **Un audio por línea del guion**: la duración real (ffprobe) manda la línea de tiempo, no los caracteres; regenerar una escena no toca las demás.

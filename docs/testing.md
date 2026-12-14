# Mutation testing

## Convención

- **Criterio: por omisión se muta.** Preferimos que sobre un test a que falte un borde crítico. Cada test de lógica
  declara `mutates(Clase::class)`: reglas, cálculos, máquinas de estado, límites (15/16, 50/51), permisos y acceso,
  dinero, plazos legales, privacidad y anonimato, aislamiento entre empresas, lo que cambia estado y lo que decide qué ve
  alguien. No se declara en controladores, FormRequests sin reglas propias, migraciones, config ni enums que solo tienen
  etiquetas.
- **Se exime solo lo que no decide nada**, con su razón en `mutationExemptClasses()`: un DTO o valor de solo constructor,
  un texto o catálogo fijo, un adaptador a un servicio externo (red, DNS, disco). Que cueste probarla no es razón.
- **Todo módulo pasa `--min=95`**, el Kernel (lo de `app/` fuera de los módulos) incluido. Un módulo debajo no es una
  decisión pendiente: es trabajo sin terminar.
- `tests/Unit/MutationCoverageTest.php` lo hace cumplir: toda clase concreta de `Actions`, `Support`, `Listeners` o `Jobs`
  de un módulo la declara algún test en `mutates()`, o está en `mutationExemptClasses()` con su razón (o su nombre termina en
  `Pages`, `Page` o `Template`: arma props o texto fijo). Una clase exenta que un test empieza a mutar sale de la lista.
- `mutates()` compara por prefijo: `mutates(Tenant::class)` también muta `TenantInvitation` y `TenantMembership`.
- Lo que PHP resuelve al compilar nunca lo marca la cobertura y saldría como "uncovered": las listas de los modelos
  (`#[Fillable]`, `$casts`, `$hidden`), las constantes (`private const int LEEWAY_SECONDS = 60;`) y los valores por omisión
  de propiedades (`protected $usesPKCE = true;`). Llevan `// @pest-mutate-ignore: <Mutador>` en su línea **y** un test que
  fije el valor (el límite exacto de la constante, la lista que se ve en la respuesta): el comentario solo dice que la
  mutación no puede medirlo, no que no se prueba.
- Mientras desarrollas, la mutación se corre en local **solo por clase**. La corrida de las clases críticas vive en CI, cada semana.
- **Un feature no está terminado sin su mutación.** La sesión que lo construye corre `composer mutate:changed` una vez, al
  final y antes de pedir el PR: muta cada módulo cuyo código de `app/` cambió respecto de `origin/main`, y cada uno pasa el
  95. Una clase nueva sin `mutates()` ni razón la frena el CI en el PR (`MutationCoverageTest`); el score lo confirma la
  corrida semanal, que no debe descubrir nada.
- Si un mutante escapa, falta un test. Si al escribirlo el comportamiento resulta mal (el mutante destapa un bug), primero
  el test en rojo y luego se corrige el código: nunca se ajusta el test a lo que el código hace. Si el mutante es
  equivalente (no cambia el comportamiento), se reporta; no se escribe un test artificial para matarlo.

## Comandos

```bash
composer test:fast                                                       # Tia: solo los tests que tu cambio afecta
composer mutate -- --class='App\Modules\Tenancy\Actions\AcceptInvitation' # una clase (o un namespace), 4 procesos
composer mutate:retry -- --class='App\Modules\Tenancy\Actions\AcceptInvitation' # lo que escapó, primero
composer mutate:critical                                                 # las clases de lógica de negocio, un módulo a la vez; CI le pone --min=95
composer mutate:changed                                                  # cierre del feature: los módulos que cambiaron, --min=95
composer mutate:full                                                     # todas las clases de mutates(), --min=95
```

Cada checkout usa su propia base de pruebas (ver `docs/setup.md`, "Worktrees en paralelo"): dos worktrees ya no se pisan. Dentro de un mismo checkout, no corras la mutación al mismo tiempo que `composer test`: comparten su base.

## Dónde corre

| Dónde | Qué muta | Umbral |
|---|---|---|
| Local, a mano | La clase que pasas con `--class` | — |
| `tests.yml` (PR y `main`) | Nada: la mutación no bloquea el merge | — |
| `mutation.yml`, domingo 23:00 (CDMX) y a mano | Las clases de `mutates()` sin controladores, FormRequests ni notificaciones (las carpetas `Notifications/` de cada módulo; el módulo `Notifications` sí entra), un módulo a la vez (`composer mutate:critical`) | 95% por módulo |

### Por qué un módulo a la vez

Pest mide la cobertura con todos los tests que corre y, para probar cada mutante, lanza un proceso con un `--filter` que
lista **cada test que cubre esa línea**. Una línea que casi toda la suite toca (el scope de tenant, un middleware) produce un
filtro de más de 128 KB, el límite del sistema para un argumento, y la corrida muere con `Argument list too long`
(pasó el 9 nov 2026, con 6086 tests, y la mutación no llegó a calcular su score). `--class` no lo arregla: solo limita
qué mutantes se generan, no qué tests corren.

`scripts/mutate-critical.sh` corre un módulo a la vez (el namespace bajo `App\Modules\`; lo demás es `Kernel`) y
`scripts/mutation-classes.php tests --plan` le da a cada uno sus clases y un `--filter` con solo los archivos de test que
declaran `mutates()` de ellas. Eso fija el tamaño del filtro al de un módulo, no al de la suite. Consecuencias:

- Un mutante lo tienen que matar los tests que declaran `mutates()` de su clase, no los de otro módulo que la toquen de paso.
  Un archivo de test que muta clases de dos módulos corre en los dos.
- `--min=95` se aplica a cada módulo, no al promedio. Un módulo que baja de 95 deja la corrida en rojo, pero los demás se corren
  igual y el log trae el score de cada uno (`=== mutation: <módulo>`).
- Una clase nueva entra sola: basta que su test declare `mutates()`. Un módulo nuevo, también.
- `mutate:full` (y `mutate` sin `--class`) no se parte así: con un filtro de esa línea compartida puede caer igual. Para medir, usa `mutate:critical`.

Si la corrida semanal falla, el workflow queda en rojo y GitHub avisa al correo de quien editó el cron; no toca ningún PR.

### Postgres con `max_locks_per_transaction = 256`

`migrate:fresh` borra todas las tablas (más de 600 relaciones con índices y secuencias) en una sola sentencia, y la mutación
lo hace en cada base paralela (`testing_test_N`) a la vez. Con el valor por omisión (64 por conexión) Postgres se queda sin
tabla de candados: `SQLSTATE[53200] out of shared memory` y la pista `increase max_locks_per_transaction`. Así pasó cuatro
domingos seguidos hasta el 23 nov 2026: 12 de 22 módulos no llegaron a tener score. El valor solo se lee al arrancar (un `pg_reload_conf()` no
basta), así que `mutation.yml` lo sube con `ALTER SYSTEM` y **reinicia** el servicio antes de migrar
(`tests/Unit/CiPipelineTest.php` lo exige). El Postgres local de Sail ya tiene 256; en una base nueva:

```bash
docker exec humetria-pgsql-1 psql -U sail -d testing -c 'ALTER SYSTEM SET max_locks_per_transaction = 256'
```

y reinicia el contenedor (`./vendor/bin/sail restart pgsql`).

### Si la corrida falla

- Se reproduce con `composer mutate -- --class='App\Modules\X\Actions\Y'` y se agrega el test que mata al mutante.
- No se baja `--min`, no se excluye la clase ni se vuelve a poner la mutación en los PR.
- El umbral solo sube: si el score sostiene más de 2 puntos por encima, súbelo en `mutation.yml` y aquí.
- La lista de clases a mutar sale de los `mutates()` (`scripts/mutation-classes.php`). Dejar una clase de lógica fuera exige
  su razón en `mutationExemptClasses()` (`tests/Unit/MutationCoverageTest.php`), según el criterio de «Convención».

### Cobertura

Unit/Feature corren en paralelo (`composer test:coverage`); como Pest no aplica `--min` en paralelo, `scripts/coverage-min.php`
lee el clover y falla bajo 90%. Los tests de navegador no aportan cobertura de PHP. Si la cobertura baja, faltan tests: no se
baja el umbral.

El 95% es el score de las clases críticas (97,44% el 1 nov 2026) redondeado hacia abajo: detecta regresiones sin fallar hoy.
Esa medición tuvo 7432 mutantes probados, ninguno escapó, y 195 "uncovered" (líneas que la cobertura no marca, como el
`mkdir` de `UpdateGeoIp`): son los que bajan el score. Un mutante que escapa es un test que falta.

# Pruebas que no fallan por azar

Una prueba que falla una vez de cada cien en CI cuesta más que una que falla siempre: nadie sabe si el cambio la rompió.
`tests/TestCase.php` siembra `mt_srand` con el nombre de cada prueba, así que Faker (`fake()`) da los mismos datos en cada
corrida del mismo código; pero basta añadir una fila o una línea a un `beforeEach` para que esos datos cambien. Una prueba
tiene que pasar con **cualquier** dato que Faker pueda dar, no solo con el de hoy.

## Reglas

1. **Datos que se buscan, se fijan.** Si una prueba busca, filtra, ordena o cuenta por un texto (`q=ana`, un nombre, un
   correo, un teléfono), todo lo que la búsqueda puede leer lleva valor explícito: nombre, correo, móvil y número de empleado.
   Un correo de Faker contiene «ana» más seguido de lo que parece.
2. **No se busca un número corto en texto con ids o fechas.** Un UUID v7 y un timestamp tienen «50000» por azar. Para afirmar
   que algo no se filtró, se busca en lo que la entrada *dice* (`auditContent($entry)` en `tests/Pest.php`: evento, sujeto y
   metadatos, sin UUID, actor ni fechas) o se usa un valor centinela que no puede salir de un id (`'E-001'`, `'Soldador secreto'`).
   `tests/Unit/FlakyPatternsTest.php` lo hace cumplir.
3. **El reloj es el de la app.** `now()`, `travelTo()`, `Carbon::setTestNow()`; nunca `time()`, `date()` ni `strtotime()`, que
   no se mueven con `travelTo` (`auth.password_confirmed_at` con `time()` hacía redirigir la página de seguridad si el reloj era otro).
4. **Una fecha fija en la prueba se acompaña de un reloj fijo.** Si el código compara contra «hoy» (vigencias, vencimientos,
   «la fecha no puede ser futura»), la prueba hace `$this->travelTo('2027-01-10 12:00:00')` antes de crear los datos; una
   prueba con `expires_at = '2027-02-01'` y el reloj real dejó de dar su resultado el 1 feb 2027.
   En el navegador, la página se abre con `visitPage()` u `openOnAppClock(visit(…))`: el navegador toma la zona de México y,
   si la prueba movió el reloj, la misma hora que el servidor. Con `visit()` solo, el calendario abría en el mes real, y el día
   que la prueba pedía del mes fijado no estaba en pantalla (falló el 1 dic 2026).
5. **Hora de México, no UTC.** De 18:00 a 24:00 en México ya es el día siguiente en UTC. Las pruebas de «hoy», «este mes» o
   «vencido» se fijan con `config('app.display_timezone')` (ver el commit 323c49c8).
6. **Orden total.** Una consulta que se compara con `toBe([...])` lleva `orderBy` con desempate (`id`), y las marcas
   que se crean en el mismo instante no se distinguen por su hora.
   `created_at` guarda segundos: dos registros de la misma prueba casi siempre empatan, con o sin `travelTo`, y Postgres
   los devuelve en cualquier orden. El desempate es `id` cuando es UUID v7 (`HasUuids`), como hace la bitácora.
7. **Navegador: se espera lo que se afirma.** Nada de `->wait(n)` antes de medir; `->assertScript(eventually('() => …'), true)`
   espera la condición (hasta 10 s), `settled()` espera a que terminen las animaciones (un toast, un menú que cierra) y
   `pathBecomes()` la ruta tras un clic que navega. La excepción son las ventanas de observación de algo que *no* debe pasar.
8. **Un nombre que se busca para probar que no se filtró no puede salir de Faker.** `tests/Support/SafeFakerNames.php`
   hace que `fake()->name()`, `company()`, `userName()` y `safeEmail()` nunca den un nombre con una palabra capitalizada
   que alguna prueba pase a `not->toContain('Rosa')` o `assertDontSee`: las lee de las propias pruebas, no hay lista que mantener.
   `memberOf()` da a cada miembro un nombre fijo (`Miembro owner`).
9. **Ninguna prueba depende de otra, del orden, del puerto ni de un id.** Cada una crea sus datos con factories.
   Un id «que no existe» se deriva del registro (`$user->id + 1`), nunca es un número fijo: las secuencias de Postgres no se
   revierten con la transacción de cada prueba y, en un shard largo, el usuario recién creado puede tomar justo el id 123.
10. **Quien recorre `resources/js` usa `frontendSourceFiles()`** (`tests/Pest.php`), no un `RecursiveDirectoryIterator` ni
    un `glob` propios: las sondas de lint de `FrontendArchitectureTest` crean y borran `zz-probe-*` mientras otras pruebas
    corren en paralelo, y un recorrido a mano tropieza con la carpeta que desapareció (`UnexpectedValueException`).
11. **Un texto no prueba que la página cambió.** Tras un clic que navega, el panel que se cierra puede decir lo mismo que la
    página nueva: se espera la ruta con `pathBecomes()` antes de afirmar lo demás.
12. **Un script que hace algo y tarda más de 1 s va en `runOnce()`.** Pest da 1 s a cada intento de `script()` y
    `assertScript()` y lo vuelve a mandar mientras el anterior sigue corriendo en la página (uno de 2.5 s corrió 16 veces):
    un script que contesta la encuesta la contestaba varias veces a la vez y escribía el comentario en tres preguntas.
    Uno que solo lee (`eventually()`) no lo necesita.
13. **La página se pinta después de `load`.** React monta el componente un momento después de que `visit()` regresa: antes de
    medir algo de la página se espera a que exista (`eventually()`), o la medida da `null` en un runner ocupado.
14. **Una página se abre con `openPath()`, nunca con `navigate()`.** Pest reintenta `navigate()` como una aserción, con 1 s por
    intento: una página que tarda más (un runner ocupado) se pide otra vez mientras carga, y la siguiente lectura cae en la
    carga nueva («Execution context was destroyed», captura en blanco). `openPath()` la abre una vez con el tiempo de toda la
    prueba. Lo mismo para recargar: `reloadPage($page)`, nunca `refresh()`, que Pest también reintenta.
    `tests/Unit/FlakyPatternsTest.php` hace cumplir las dos.
15. **La accesibilidad se revisa con `accessible($page)`, nunca con `assertNoAccessibilityIssues()`.** Pest le da a axe 5 s fijos,
    sin importar el timeout de la suite, y una página con el hilo principal ocupado (los videos de la landing en un runner sin
    GPU) se quedaba sin ellos aunque axe tarda una décima de segundo. `accessible()` revisa lo mismo con el tiempo de la prueba.
    `tests/Unit/FlakyPatternsTest.php` lo hace cumplir.
16. **Una hoja que cierra sigue en la página mientras sale.** Radix la deja con `data-state="closed"` durante la animación y
    la página ya recibe clics: la hoja siguiente abierta antes da dos `[role=dialog]`, y el selector o el `querySelector` lee
    la que se va (dos botones de enviar en modo estricto, un enlace `null`). Tras cerrar una hoja y antes de abrir otra,
    `->assertScript(noDialogLeft(), true)`; un `querySelector` sobre un diálogo recién abierto va en `eventually()` y con
    `[data-state=open]`. Un correo que una aserción de privacidad busca por dominio tampoco sale de Faker: cada página comparte
    el usuario con sesión, y `memberOf()` le da un `safeEmail()` al azar.

## Cómo se estresa

Dos variables de entorno, leídas por `tests/TestCase.php`, cambian los datos y el reloj de toda la suite sin tocar un test:

| Variable | Qué hace | Ejemplo |
|---|---|---|
| `TEST_SEED` | Se mezcla en la semilla de cada prueba: otros nombres, correos y números de Faker | `TEST_SEED=7` |
| `TEST_NOW` | Cada prueba arranca con su reloj en ese instante (UTC) y sigue corriendo; las que fijan su hora no cambian | `TEST_NOW='2026-11-14 23:59:59'` |

```bash
TEST_SEED=7 TEST_NOW='2028-02-29 05:30:00' vendor/bin/pest --parallel --processes=4 --exclude-testsuite=Browser,Ssr --compact
```

Relojes que valen la pena: 2026-11-15 03:00 UTC (sábado 21:00 en México), 31 dic 23:59:59 UTC, 29 feb de un año bisiesto,
el 1 de enero 00:00 UTC, domingo y lunes, y uno de años adelante (una fecha fija del 2027 que ya pasó se nota). Un reloj **anterior** a las
fechas fijas de las pruebas no es un caso real (el tiempo solo avanza) y falla por diseño las pruebas de «fecha futura».

Una prueba o un archivo sospechoso se repite aislado: `for s in $(seq 1 20); do TEST_SEED=$s php artisan test --compact ruta; done`.
Vitest: `for i in 1 2 3 4 5; do npm run test:js; done`.

# CI (`.github/workflows/tests.yml`)

Los jobs corren en paralelo; `ci`, el check obligatorio, espera a todos:

| Job | Qué hace |
|---|---|
| `changes` | Decide si el cambio necesita el pipeline (`scripts/ci-code-changed.sh`) y si toca las dependencias (`scripts/ci-dependencies-changed.sh`). Solo baja `scripts/`. |
| `build` | Construye el frontend una vez (`npm run build:ssr`) y lo sube como artefacto `assets`: `public/build`, `bootstrap/ssr` y los archivos de Wayfinder. |
| `checks` | Auditoría (solo si el cambio toca `composer.*`, `package*.json` o `scripts/npm-audit.sh`; `audit.yml` audita `main` cada día), Pint, PHPStan (con su caché de resultados), `vp check`, tsc y Vitest. No construye: genera Wayfinder con `wayfinder:generate --with-form`. |
| `tests` (4 shards) | Unit y Feature con PCOV; cada shard guarda su cobertura (`--coverage-php`) y sus tiempos (`timings-tests-N`). |
| `coverage` | Junta la cobertura de los shards (`scripts/coverage-merge.php`, con el merger de php-code-coverage) y aplica el 90 % (`scripts/coverage-min.php`). |
| `browser` (8 shards) | Pest Browser con 3 procesos por shard (con 4, cuatro Chromium, cuatro PHP y Postgres se peleaban los 4 núcleos y los pasos vencían al azar); guarda sus tiempos (`timings-browser-N`). Si falla, sube las capturas (`tests/Browser/Screenshots`) como artefacto; luego corre otra vez solo las pruebas que fallaron (`scripts/browser-failures.php` lee el JUnit), hasta 3 veces y ahora con trace de Playwright (`BROWSER_TRACE=1`), y sube el trace de la primera repetición que falla (`tests/Browser/Traces`; se abre con `npx playwright show-trace`). Si pasan las 3, no hay trace: el log y el resumen del run dicen «Pasó en la repetición: inestable» con el nombre de cada prueba. El trace en cada prueba volvía lentos los shards hasta su límite. |
| `ssr` | El bundle SSR con un Node real (usa el del job `build`: `SSR_PREBUILT=true`) y la imagen `ssr` con Docker. |

## Los shards

Un shard dura lo que duran sus pruebas, y la corrida, lo que dura el shard más lento: un reparto disparejo es tiempo perdido
y, si un shard pasa sus 30 min, una corrida roja (sale como «cancelled»). Pest reparte por **tiempo** con
`tests/.pest/shards.json`: de mayor a menor, cada clase al shard con menos carga. Un archivo nuevo sin tiempo va por turno y
Pest avisa que el archivo está viejo.

- **Los tiempos salen del CI, no de una Mac.** Cada shard guarda su JUnit (`--log-junit`) como artefacto `timings-*` por
  30 días. Para actualizar el archivo, con la última corrida verde de `main`:

  ```bash
  gh run download "$(gh run list --workflow tests.yml --branch main --status success --limit 1 --json databaseId -q '.[0].databaseId')" -p 'timings-*' -D /tmp/timings
  php scripts/shard-timings.php tests/.pest/shards.json /tmp/timings/*/*.xml
  ```

- **Nunca con `--update-shards` de Pest.** Reescribe el archivo entero con una sola corrida, y una corrida de Browser y Feature
  a la vez mide su pelea por la CPU, no las pruebas: el 17 nov 2026 le dio 1270 s a `DemoStoriesTest` (tarda 146 s), Pest
  la dejó casi sola en un shard y los otros dos cargaron 7000 pruebas cada uno. (Esos 1270 s eran reales en parte: ver
  «Autovacuum», abajo.) `scripts/shard-timings.php`
  conserva las clases que los reportes no traen: se puede medir una suite sin perder la otra.
- Se actualiza cuando un shard tarda notablemente más que los otros, o cuando Pest avisa de muchos archivos nuevos.
- El archivo guarda el tiempo de cada clase, no el número de shards: Pest reparte al correr (`--shard=N/4`), así que cambiar
  cuántos shards hay no exige reescribirlo.
- Unit y Feature van en **4 shards** desde el 1 dic 2026: con 3, un shard corrió sus 7358 pruebas en 856 s y la escritura de
  su cobertura se cortó a los 15 min del paso (#228).

## El runner

- El repo es **público a propósito**: `ubuntu-latest` de GitHub da 4 vCPU y 16 GB gratis en un repo público y 2 vCPU y 7 GB
  en uno privado, y el pipeline es pesado. Con `--parallel` Pest abre un proceso por núcleo, así que pasarlo a privado
  duplica el tiempo de cada shard (pasó el 26 nov 2026: de ~16 a ~28 min) y además cobra los minutos del plan. Por eso nada
  de infraestructura entra a Git (`CLAUDE.md`, Seguridad): ni IPs de servidores, ni endpoints de cuentas, ni hosts
  internos, ni secretos. El job `changes` lo revisa en cada PR (`scripts/infra-details.php`).
- Las pruebas esperan a Postgres más que a la CPU (~40 % de uso en la historia de la demo): Postgres corre en el mismo runner.
- `main` está protegido con un ruleset: solo entra por PR, con `ci` en verde y la rama al día con `main` (así `main` queda
  probado tal como entra); nadie empuja directo ni reescribe su historia. La cola de merge solo existe en repos de una
  organización: el `merge_group` de `tests.yml` queda listo para cuando lo sea.

## Autovacuum

Una prueba corre dentro de una transacción que nunca se confirma (`RefreshDatabase`). Si autovacuum analiza una tabla a
media prueba, no cuenta las filas que esa transacción insertó: guarda la tabla como vacía (`reltuples = 0`) y el planner
elige planes para tablas vacías (nested loops que recorren cada fila por fila). Así, la historia de la demo pasó de ~2.5 min
a más de 30 en ~1 de cada 4 corridas del CI desde el 25 nov 2026, sin poderse reproducir sola en una Mac: hacen falta cambios
previos en ese worker para que el análisis se dispare. El mecanismo lo confirma Tom Lane
(https://www.postgresql.org/message-id/28701.1556221558%40sss.pgh.pa.us) y otros proyectos lo arreglaron igual.

- En CI, autovacuum está apagado (la acción `setup`): la base muere con el job.
- Una prueba que siembra mucho y luego consulta mucho corre `ANALYZE` dentro de su transacción tras sembrar (lo hace
  `DemoStoriesTest`): cuenta sus propias filas y deja fuera a autovacuum hasta el final, también en local.

## Lo demás

- Postgres en CI vive en un tmpfs y con `fsync`, `synchronous_commit`, `full_page_writes` y `autovacuum` apagados (la acción
  `setup`): la base muere con el job.
- Solo `build` y `checks` cancelan la corrida al fallar (son los rápidos). Los shards terminan aunque otro falle: la corrida
  muestra todos los fallos de una vez, cada uno con su log, y «Re-run failed jobs» repite solo el shard rojo.
- El paso de pruebas de `tests` y `browser` se corta a los 15 min: un cuelgue no quema los 30 del job.
- `assets` y la cobertura de cada shard se guardan 7 días: un job que se repite días después todavía los encuentra.
- `deploy.yml` guarda en caché solo las capas de las imágenes que publica (`mode=min`): con `mode=max` la caché de BuildKit
  pasaba los 10 GB del repo y empujaba fuera las de vendor, npm y Playwright.
- Los navegadores de Playwright se guardan en caché por la versión de Playwright.
- Cada job tiene `timeout-minutes`.
- En local nada cambia: `composer test` mide la cobertura en una sola corrida (`test:coverage`) y `composer setup` construye.

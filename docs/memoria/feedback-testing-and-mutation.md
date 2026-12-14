---
name: feedback-testing-and-mutation
description: Decisiones y lecciones sobre mutación, CI y velocidad de pruebas
metadata:
  type: feedback
---

- **Mutación**: solo semanal en CI (`mutation.yml`), nunca en PR ni como requisito de `ci`; `--min=95` solo sube, jamás se baja ni se excluye la clase: si falla, falta el test que mata al mutante (y si destapa un bug, se corrige el código). Por omisión todo se muta; se exime solo lo que no decide nada (DTO, texto o catálogo fijo, adaptador externo) con su razón en `MutationCoverageTest`. Todo módulo, Kernel incluido, ≥95. El dueño prefiere pruebas de sobra a un borde crítico sin cubrir, pero no pruebas escritas solo por el número. Constantes: ignore solo si una prueba ya las fija. Una cláusula de ignore que un permiso niega no se agrega sin su OK.
- **Local**: `composer mutate:changed` (acotado) forma parte de cerrar un PR; la corrida completa no es local. El 2026-11-30 el dueño dijo «no deben correr mutate testing individual», se leyó como «ni mutate:changed» y se frenaron 9 sesiones; aclaró que era la corrida completa. Si objeta algo de mutación, confirmar a cuál se refiere antes de difundir.
- **Puntajes falsos**: pasar `--parallel --processes=4` y repetir `--filter` por mutante hace que pest-mutate cuente el error de salida como «matado» (un control sin asserts «mató» todo). Verificar con un control sin aserciones.
- **CI lento (2026-11-26)**: `tests/.pest/shards.json` desactualizado dejó un reparto ~734/7000/7000 y timeouts de 30 min (aparecen como «cancelled»); `--update-shards` sobrescribe el archivo completo, así que nunca con un subconjunto (CLAUDE.md: se escribe con tiempos del CI). Runners de repo privado: 2 vCPU; las pruebas están limitadas por la base. Para decidir si ya se arregló, mirar el historial de `tests.yml` y `shards.json`.
- **Flaky conocidos** (por datos aleatorios o tiempos): Faker se siembra por prueba; esperar con `pathBecomes()` antes de `assertPathIs`; un test de calendario falla el último día del mes; hubo un flake de navegador en vacaciones/WorkerAppOffline sin causa aislada: si reaparece, investigarlo en su propio PR.

---
name: feedback-agents-and-heavy-runs
description: Subagentes (modelo, ritmo, paralelismo) y corridas pesadas (capacidad, máx. 2 suites); trampas de agentes
metadata:
  type: feedback
---

- **Modelo**: Opus por omisión; Fable solo para análisis realmente difícil («usa agents de opus a menos que realmente sea importante usar fable», 2026-11-15). Las reglas viejas de Sonnet quedaron reemplazadas. Después de cada tanda, un verificador comprueba que los huecos realmente se cerraron.
- **Ritmo** (2026-11-10: un renglón tardó ~2 h porque cada subagente arrancaba en frío y corría 9,000+ pruebas): agrupar renglones chicos en un subagente; cada brief pide iterar con pruebas acotadas y correr lo amplio una sola vez al cerrar el renglón. Todo brief lleva la regla de pruebas acotadas.
- **Paralelo**: por omisión secuencial; el dueño aprobó carriles paralelos (2026-11-12 «paralelos si no se traban, secuenciales si no»; 2026-11-30 un segundo carril) cuando las tareas casi no comparten archivos: worktree propio (`composer worktree:setup`) y base propia, el controlador fusiona. Proponer 2 carriles al inicio con ganancia/costo. Nunca dos implementadores en el mismo worktree. Avisarle cuando terminan los agentes en paralelo para que revise. (Nota de 2026-11-16: un hook impedía escribir en otros worktrees desde la sesión principal; puede estar obsoleto, verificar.)
- **Capacidad** (2026-12-02): antes de algo pesado (suites, navegador, mutación, build, PHPStan completo, renders) revisar si hay otras corridas y la carga frente a los núcleos (comando en `docs/testing.md`); si está ocupada, esperar; nunca matar la corrida de otra sesión. Cuatro suites completas a la vez (carga ~33) agotaron la memoria compartida de Postgres y causaron fallos al azar (el supuesto «deadlock»). Máx. dos pesadas simultáneas.
- **Trampas**: las funciones auxiliares globales en archivos Pest comparten namespace (un `refused()` duplicado rompió la suite en paralelo). Los subagentes admiten que no corrieron pruebas de navegador: córrelas tú. Los resúmenes de subagentes no son prueba: revisar diff y resultado.

---
name: feedback-pr-and-push-workflow
description: Cómo quiere el dueño que se abran PRs, se empuje y se orqueste: nada hasta que lo diga, un trabajo = un PR, orquestador único para pushes
metadata:
  type: feedback
---

**Reglas**
- No abrir PR ni empujar hasta que el dueño lo diga («crea el PR»). Se construye completo, se itera, y al final se pregunta una vez «¿Creo el PR?». Commits atómicos dentro de la rama. Un trabajo = un PR, sin PRs apilados ni partidos (el dueño trabaja solo; cada PR extra es otro CI que esperar). Si él pide explícitamente juntar lo de una sesión en un solo PR, se junta.
- Orquestación («orquestar sesiones pendientes», 2026-11-29): él autorizó a UNA sesión orquestadora a empujar, abrir PR, activar auto-fix/auto-merge y resolver conflictos. Los workers terminan, mergean main solo si son cabeza de cola, resuelven registros por unión, commitean sin empujar y avisan «lista: rama @ sha». El orquestador verifica (al día, sin `.superpowers/`, fixtures en `tests/Fixtures/`) y empuja. Cada merge deja los demás PR atrasados: `gh pr update-branch` uno por uno. Las sesiones ociosas se estancan en silencio (una estuvo 8 h): revisarlas y empujarlas sin esperar al dueño. Bugs que él reporta a medio camino van a la sesión dueña de esa área, cada uno en su PR chico.
- Máx. dos suites pesadas a la vez durante la orquestación (ver [[feedback-agents-and-heavy-runs]]).

**Antes de empujar (lección de un PR de SSO, 2026-11-18)**: falló el CI dos veces por pruebas transversales que solo ve la suite completa: una acción de bitácora nueva sin su etiqueta en español en `resources/js/lib/audit.ts`, y una ruta nueva cuyo primer segmento no estaba en `TenantRules::RESERVED_SLUGS`. Al agregar ruta, evento de auditoría, clave de config o módulo, buscar su hermano más parecido y todos los sitios donde se registra (etiquetas, slugs reservados, listas de rutas y seguridad, cobertura de Humi). Palabras del dueño: «esto no puede volver a pasar ni en chiste».

**Cuándo verificar (aclarado por el dueño, 2026-12-13):** NO se verifica cada push; se verifica una vez al final del feature, con las formas que marca CLAUDE.md (pruebas acotadas mientras se trabaja; al cerrar: Pint, PHPStan, `npm run check`, tipos, `composer mutate:changed` y lo que CLAUDE.md pida; el CI es la verificación completa). Lo que el PR de SSO enseñó sigue valiendo para ese cierre: las pruebas transversales solo las ve una corrida amplia. El hook y el script `verify-before-push` de la regla vieja ya no existen; no estampar nada a mano.

**Detalles**: el modo de merge (merge commit o squash) no está unificado: preguntar o seguir el PR. No fusionar con bypass de administrador: deja el CI sin confirmar.

Barra de avance de respuestas contra la muestra requerida; equivale a `Progress` de shadcn.

**Recibe:** `value`, `max`, `label` (para `aria-label`; sin él la barra es decorativa y se oculta al lector, porque el texto de al lado ya dice lo mismo) y `urgent` opcional.

- Relleno `primary`; con la muestra completa cambia a `chart-3` para mostrar que se cerró, sin pasar a verde semáforo.
- `urgent` la pinta en terracota (`risk-alto`) mientras un plazo vence o ya venció, también llena: un plazo vencido es urgente, no cerrado. Es urgencia, no un nivel de riesgo (`design-system.md`, «Los tonos `risk-*` fuera de la escala»). Así la usa el plazo de una queja (`complaints/due-bar`).
- Pista `muted` de 8 px; ninguna pantalla dibuja su propia barra de avance (`DesignSystemReuseTest`). Una barra que compara cifras (los escenarios de compensación) es `BarMeter`.
- Siempre acompaña a una cifra escrita (“142 de 186”); la barra sola no basta.

### Dónde va un flujo de preguntas (`FlowProgress`)

`components/humetria/flow-progress.tsx`: «Pregunta 1 de 8», lo que falta (o nada) y la barra de 6 px en `track`. Lo usan
los documentos que se escriben con preguntas, el canal de quejas, «¿Te aplica?» de NOM-037 y las dos preguntas de salud de
Ley Silla del portal. `size="portal"` lee la etiqueta a 16 px, como el resto del portal; en el panel va en `small`. Ningún
flujo dibuja sus puntos o segmentos a mano (`TeleworkSeatingScaleTest`).

### Las etapas de una ruta o de un caso (`StageBar`)

`components/humetria/stage-bar.tsx`: un segmento por etapa, lleno en `primary` si ya se dio, con contorno donde va
(`current`) y en `track` lo que sigue; `aria-hidden`, porque el texto de al lado lo dice. Por omisión cada segmento mide 16 px con 3 de separación:
112 px con las seis etapas de una ruta (el panel de inicio, NOM-037, Ley Silla) y 54 px con los tres niveles de la
evidencia de un día en el reporte de asistencia (`attendance/report-evidence`), en lugar de tres puntos a mano. Con `wide` llena su fila con una columna por etapa y
el nombre de cada una debajo: las cuatro etapas de una queja (`complaints/case-steps`). Ninguna pantalla dibuja sus
segmentos a mano (`DesignSystemReuseTest`).

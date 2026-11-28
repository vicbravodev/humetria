Barra de avance de respuestas contra la muestra requerida; equivale a `Progress` de shadcn.

**Recibe:** `value`, `max`, `label` (para `aria-label`; sin él la barra es decorativa y se oculta al lector, porque el texto de al lado ya dice lo mismo) y `urgent` opcional.

- Relleno `primary`; con la muestra completa cambia a `chart-3` para mostrar que se cerró, sin pasar a verde semáforo.
- `urgent` la pinta en terracota (`risk-alto`) mientras un plazo vence o ya venció, también llena: un plazo vencido es urgente, no cerrado. Es urgencia, no un nivel de riesgo (`design-system.md`, «Los tonos `risk-*` fuera de la escala»). Así la usa el plazo de una queja (`complaints/due-bar`).
- Pista `muted` de 8 px; ninguna pantalla dibuja su propia barra de avance (`DesignSystemReuseTest`). Una barra que compara cifras (los escenarios de compensación) es `BarMeter`.
- Siempre acompaña a una cifra escrita (“142 de 186”); la barra sola no basta.

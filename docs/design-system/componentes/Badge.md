Etiqueta corta de estado o categoría (`components/ui/badge.tsx`, sobre `Badge` de shadcn).

**Recibe:** `variant` (`default`, `secondary`, `success`, `warning`, `destructive`, `outline`, `count`, `count-muted`) y el texto.

- Píldora de 26 px (`pill-[26px]`: extremos redondos y la franja que su curva esconde sumada al texto), 13 px en 500, con relleno suave y un punto del color del texto antes de él. Nunca un bloque sólido de color. Quien la usa no la encoge ni cambia su texto (`h-5`, `px-2`, `text-caption`): solo una que envuelve una etiqueta larga crece de alto (`DesignSystemReuseTest`).
- `default`: `primary` sobre `accent` (en curso, activo). `secondary`: `muted-foreground` sobre `secondary` (borrador, cerrado, sin empezar). `success`: tonos de `risk-bajo` (listo, confirmó, activada). `warning`: `warning-foreground` sobre `warning` (por aprobar, vence pronto, Consola). `destructive`: tonos de `risk-alto` (rechazado, vencido). `outline`: `card` con borde y punto `muted-foreground` (categorías neutras).
- `count`: cuántas cosas esperan a la persona (una herramienta del portal, los acuses pendientes), en `primary` sólido, sin punto y con cifras tabulares. `count-muted`: cuántas tiene un grupo, sin nada que hacer (una columna del tablero de medidas), en `muted`. Ninguna otra pastilla de 20 a 26 px se dibuja a mano (`DesignSystemReuseTest`).
- El texto siempre dice el estado; el color nunca va solo.
- Para niveles de riesgo usa `RiskLevel`, no Badge.
- Ajuste óptico: el punto (6 px) queda concéntrico en la curva del inicio (`pill-lead-1.5`: (26 − 6) / 2 = 10 px). La
  curva del lado del texto esconde en promedio (1 − π/4) del radio, así que ese lado suma la franja (≈ 12.8 px) y se ve a
  10 px. Lo calcula la utilidad `pill` de `resources/css/app.css` con el radio real; nunca a mano.
- Toda píldora con texto usa la utilidad: `pill-{alto}` (`pill-8`, `pill-[26px]`; también responsiva, `xl:pill-9`) fija el
  alto, el radio y el padding con la franja; `pill-pad-{n}` cambia el padding base (10 px por omisión);
  `pill-lead-{tamaño}` deja un punto o ícono al inicio concéntrico con la curva y `pill-trail-{tamaño}` hace lo mismo al
  final (el chevron del equipo en el organigrama, `pill-6 pill-trail-3`; el botón de quitar de una persona elegida,
  `pill-8 pill-lead-6 pill-trail-5.5`). No escribas `rounded-full` con `px-*` en una píldora con texto.

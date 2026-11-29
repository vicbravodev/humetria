Etiqueta corta de estado o categoría (`components/ui/badge.tsx`, sobre `Badge` de shadcn).

**Recibe:** `variant` (`default`, `secondary`, `success`, `warning`, `destructive`, `outline`, `count`, `count-muted`) y el texto.

- Píldora de 26 px (`rounded-full`), 13 px en 500, con relleno suave y un punto del color del texto antes de él. Nunca un bloque sólido de color. Quien la usa no la encoge ni cambia su texto (`h-5`, `px-2`, `text-caption`): solo una que envuelve una etiqueta larga crece de alto (`DesignSystemReuseTest`).
- `default`: `primary` sobre `accent` (en curso, activo). `secondary`: `muted-foreground` sobre `secondary` (borrador, cerrado, sin empezar). `success`: tonos de `risk-bajo` (listo, confirmó, activada). `warning`: `warning-foreground` sobre `warning` (por aprobar, vence pronto, Consola). `destructive`: tonos de `risk-alto` (rechazado, vencido). `outline`: `card` con borde y punto `muted-foreground` (categorías neutras).
- `count`: cuántas cosas esperan a la persona (una herramienta del portal, los acuses pendientes), en `primary` sólido, sin punto y con cifras tabulares. `count-muted`: cuántas tiene un grupo, sin nada que hacer (una columna del tablero de medidas), en `muted`. Ninguna otra pastilla de 20 a 26 px se dibuja a mano (`DesignSystemReuseTest`).
- El texto siempre dice el estado; el color nunca va solo.
- Para niveles de riesgo usa `RiskLevel`, no Badge.

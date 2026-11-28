Etiqueta corta de estado o categoría (`components/ui/badge.tsx`, sobre `Badge` de shadcn).

**Recibe:** `variant` (`default`, `secondary`, `success`, `warning`, `destructive`, `outline`) y el texto.

- Píldora de 26 px (`rounded-full`), 13 px en 500, con relleno suave y un punto del color del texto antes de él. Nunca un bloque sólido de color.
- `default`: `primary` sobre `accent` (en curso, activo). `secondary`: `muted-foreground` sobre `secondary` (borrador, cerrado, sin empezar). `success`: tonos de `risk-bajo` (listo, confirmó, activada). `warning`: `warning-foreground` sobre `warning` (por aprobar, vence pronto, Consola). `destructive`: tonos de `risk-alto` (rechazado, vencido). `outline`: `card` con borde y punto `muted-foreground` (categorías neutras).
- El texto siempre dice el estado; el color nunca va solo.
- Para niveles de riesgo usa `RiskLevel`, no Badge.
- Ajuste óptico: el punto (6 px) queda concéntrico en la curva del inicio (10 px de padding + 3 px = radio de 13 px). La
  curva del lado del texto esconde en promedio (1 − π/4) del radio, así que ese lado suma la franja:
  `pe-[calc(0.625rem+(1-pi/4)*13px)]` (≈ 12.8 px) y se ve a 10 px. Con otro alto se recalculan los dos números con el radio
  real, nunca con el 9999 px de `rounded-full`.

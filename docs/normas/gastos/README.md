# Gastos (anticipos, reembolsos y comprobación con CFDI) en Humetría

- [`criterios.md`](criterios.md): **cómo funciona Gastos y por qué**, criterio por criterio (C-01 a C-20), con su
  fuente y con lo que es decisión de Humetría rotulado como tal. Manda sobre cualquier otro documento en cuanto a la
  interpretación, y es el documento que Humi consulta.
- El diseño del módulo: [`docs/superpowers/specs/2026-11-26-expenses-design.md`](../../superpowers/specs/2026-11-26-expenses-design.md)
  (registro histórico; si choca con el código, los tests y estos criterios, ganan estos).

Gastos no es un sistema contable: Humetría no calcula impuestos, no decide qué deduce la empresa ni mueve dinero. Registra
lo que se pidió, quién lo aprobó, qué se comprobó y cómo se resolvió, y avisa de lo que la ley hace importante.

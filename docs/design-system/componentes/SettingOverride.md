Un ajuste que una parte puede tener propio sobre el todo: las reglas de un centro de trabajo sobre la política de la empresa
(Asistencia › Centro › «Cómo marcan aquí», criterio 4.1 de jornada). Dice de dónde viene el valor que rige, cuál es y quién
lo cambia.

**Recibe:** `id`, `label`, `state` (`inherited`, `own` o `locked`), `stateLabel` (las palabras del estado en esa pantalla:
«De la empresa», «Propia del centro», «Bloqueada»), `value` (el valor que rige, escrito), `note` (opcional) y `control`
(opcional).

- El estado va en un `Badge`: `secondary` heredado, `default` propio (el único en el acento: es lo que cambió) y `outline`
  bloqueado, con el candado de 16 px junto al valor. El texto del estado siempre lo dice: el color no basta.
- `note` dice lo que dice el todo cuando el valor es propio («La empresa: pedir el QR.») y por qué no se puede cambiar
  cuando está bloqueado («Sin zonas, el QR se pide en toda marca…»). Lo propio guardado que no se aplica se dice ahí.
- `control` va a la derecha (256 px) y bajo el texto en el celular; su primera opción es volver al valor del todo
  («Como la empresa (bloquear la marca)»). Sin control cuando está bloqueado o para quien solo consulta.
- Varias filas van una bajo otra con `divide-y`, dentro de la tarjeta de lo que ajustan; nunca una tarjeta por fila.
- Aflojar lo que rige pide un motivo en un `FormDialog` antes de guardar; endurecer guarda al instante.

Una pregunta de evidencia sobre las marcas de un día, en palabras y con su ícono (Asistencia › Persona y el reporte para la
autoridad): ¿leyó el código del centro?, ¿estaba en la zona?

**Recibe:** `kind` (`qr` con el ícono del código, `zone` con el del pin) y `tally` (`met` de `of`, o un `state` que
reemplaza la cuenta: `qrTally` y `zoneTally` de `lib/attendance/person.ts`).

- Dice la cuenta («Código 3 de 4», «En zona 4 de 4») o, cuando la pregunta no aplica, por qué: «No se pide», «En campo»,
  «A distancia», «Ubicación borrada», «Tableta del centro».
- En `muted-foreground`; pasa a `warning-foreground` solo cuando una marca a la que se le pedía no cumplió. El texto
  siempre lo dice: el color no basta.
- Texto `sm` en una línea (`whitespace-nowrap`), ícono de 16 px; van en pareja, código y zona, junto a las cifras del día.
- Resume; el detalle de cada marca está en `MarkEvidenceTable`, al abrir el día.

Las marcas de un día, una por fila, con la evidencia de cada una (Asistencia › Persona, al abrir un día; la corrección que
se revisa). Es lo que RH muestra si alguien pregunta cómo se tomó una marca.

**Recibe:** `marks` (las del día) y `action` (opcional: lo que va junto a una marca, como «Ver en el mapa»).

- Columnas: Marca (la hora en 600 y el tipo debajo; «(día siguiente)» si cruzó la medianoche), Código QR, Ubicación (el
  centro visitado, la zona o por qué no hay, y los metros en `caption` para quien administra el registro), Llave (con qué
  firmó: su llave de acceso, la llave del teléfono o su gafete y su PIN) y Estado.
- Lo que no cumplió lo que se pedía (sin QR, fuera de la zona, un estado que requiere atención) va en
  `warning-foreground`, con palabras que lo dicen.
- Es una `StackedTable` sobre `card` con cabecera `muted`: en el celular cada marca es una tarjeta que empieza por su hora;
  las celdas parten línea en lugar de desplazarse.
- Nunca coordenadas: la ubicación exacta solo se ve en el mapa de una marca, que queda en la bitácora.

La línea del día: un día de asistencia como una fila sobre un eje de horas que comparten todos los días de su bloque
(Asistencia › Persona, el reporte para la autoridad y la corrección que se revisa; lienzo «DayTrack»). Se lee de un vistazo
cuándo entró, cuándo salió, qué pausó y qué falta.

**Recibe:** `day` (las marcas, los tramos y el horario del día, de `lib/attendance/day-track.ts`), `window` (las horas que
comparten las filas del bloque: `trackWindow`), `size` (`sm` en una fila, 28 px; `md` en el día abierto, con la hora de
cada marca arriba y abajo) y `label` («Lunes 2 de noviembre», para un lector de pantalla).

- Tramos: trabajado en `primary`; el tiempo extra es la cola del último tramo en `risk-medio`, y en `risk-muy-alto` el de un
  día de más de 12 h; la pausa, una línea punteada `muted-foreground`; lo que falta (entrada sin salida o salida sin
  entrada) un rayado corto de 48 px que nunca llega a una hora; lo pedido en una corrección, un contorno `primary`
  discontinuo. Radio `rounded-mark`.
- Marcas por su forma, nunca solo por color: en línea, punto lleno; sin conexión, punto vacío; corrección de RH, rombo;
  pedida, círculo discontinuo. La hora de entrada del horario es una raya vertical `muted-foreground`.
- Cada tramo, marca y la raya del horario dicen lo que son en un `Tooltip` al pasar el cursor y al enfocarlos (`Tab`, con
  el anillo de foco); la fila entera se lee como una frase (`role="group"`).
- El eje (`DayTrackAxis`) va una vez arriba del bloque, con líneas de hora tenues que la fila `md` aparta de sus etiquetas.
- Necesita ancho: en una fila de la semana se dibuja desde `lg` (Persona) o `xl` (reporte); debajo, el rango «08:00 a
  16:40» y las cifras dicen lo mismo. En papel la dibuja `PrintTrack` (el PDF del reporte) con las mismas formas.
- «Cómo leer la línea del día» (`TrackLegend`) va plegada bajo la lista y muestra solo lo que las filas de esa página
  tienen; se dibuja donde se dibuja la línea.

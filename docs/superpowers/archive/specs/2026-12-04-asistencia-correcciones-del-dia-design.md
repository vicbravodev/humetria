# Asistencia: correcciones del día y cuatro ajustes

Aprobado por el dueño el 2026-12-04 («Aprobado, construye»): el lienzo y sus ocho decisiones.
Lienzo: https://claude.ai/artifact/7HBWFc3xcqnT3HDKgx6SdF (tableros 00 a 07; textos de pantalla: los del lienzo).

## Por qué

Una persona pidió corregir las cuatro marcas de un día. Cada solicitud se valida sola, así que RH solo podía aprobar la
salida mal escrita (06:58 por 18:58) y las otras tres salían imposibles. En la misma revisión salieron: etiquetas de la
línea del día encimadas y un «-1:00», la semana por omisión era la anterior, ocho semanas antes del ingreso y un «Fijar
horario» que no llevaba a nada.

## Las ocho decisiones

1. No se envía una corrección cuyas horas no cuadran; se dice por qué. Cuenta lo ya pendiente de ese día.
2. RH puede aprobar parte de un día, marca por marca, si lo aprobado deja el día en orden. Rechazar siempre se puede.
3. «Pendientes · N», Pendientes de la empresa y Humi cuentan días (persona + día), y la lista se pagina por día.
4. Un solo aviso por resolución.
5. La corrección directa de RH no cambia.
6. Párrafo nuevo en el criterio 5.4: el día se pide y se resuelve junto y se valida como queda; cada marca sigue siendo
   una corrección nueva. El texto del acuerdo no cambia.
7. Portal: «Corregir este día» sustituye al lápiz por marca y a «Me faltó una marca». La marca rechazada abre la misma hoja.
8. La persona no retira ni cambia lo pendiente; RH lo rechaza.

## Los cuatro ajustes

- **Línea del día:** la ventana no empieza antes de 00:00 salvo que un punto sea de verdad negativo (y entonces muestra la
  hora real, nunca «-1:00»). En tamaño md las etiquetas solo van donde caben en dos franjas; las marcas pegadas comparten
  «00:36 – 00:43 · 4 marcas».
- **Semana por omisión:** la semana en curso, en el resumen y en la persona. «Necesita tu atención» sigue hablando de la
  última semana cerrada («Semana del 23 al 29 de nov: 6 personas sin confirmar»); su número es el de la pestaña a la que lleva.
- **Horario que empieza después:** «Su horario empieza el 4 dic» en vez de «Fijar horario». El cálculo (criterio 2.6) no cambia.
- **«Últimas semanas»:** empieza en la semana del ingreso; una semana anterior con marcas se muestra; sin fecha de ingreso,
  ocho. «Sin marcas» no se confirma; con horario dice cuántos días quedaron sin cubrir.

## Modelo

Una `CorrectionRequest` por marca, como hoy. Columna nueva `day` (date, anulable, aditiva): el día de jornada de la
solicitud, escrito al pedirla. **Cambio contra lo dicho al aprobar («sin migración»):** sin columna no se puede contar ni
paginar por día en SQL, y calcularlo al leer parte en dos una noche olvidada. Las filas que existen se rellenan en la
migración; una sin `day` (código anterior tras un regreso) se lee con la fecha de `proposed_at` en America/Mexico_City.

El día lo resuelve el servidor, con la misma regla que «Mi semana» (`EffectiveMarks`): el de la marca que se corrige, o el
que le toca a la marca agregada dentro del registro ya con todo lo que se pide.

- **Validación:** `CorrectedSequence` aplica una lista de cambios y corre `MarkSequence` una vez; dice qué par no cuadra.
- **Pedir:** un lote, una firma, una transacción; con lo pendiente de esos días; `MAX_PENDING` contra pendientes + N.
- **Resolver:** por solicitud: aprobar, rechazar o dejar pendiente. Se valida lo aprobado. Un `CorrectionResolved`.
- **Pestañas:** un día con algo pendiente está en Pendientes; si no, con algo aprobado en Aprobadas («Aprobada en parte» si
  además hay rechazadas); si no, en Rechazadas.
- Las vistas previas (portal y RH) repiten la regla de secuencia en TypeScript; manda el servidor.

## Pruebas existentes que cambian, y por qué decisión

- Semana por omisión (WeekPeriod, resumen, persona): ajuste «semana en curso».
- «Últimas 8 semanas»: ajuste «Últimas semanas».
- `CorrectionRequestTest`, `ResolveCorrectionTest` y quienes llaman a las acciones o a sus rutas: cambia la forma de la
  llamada (lote). Sus aserciones se conservan, salvo las que pedían horas que no cuadran (decisión 1).
- Cola, pendientes y Humi: cuentan días (decisión 3).
- Pruebas de navegador del portal y de la cola: pantallas nuevas (decisiones 2 y 7).

Todo lo demás no se toca.

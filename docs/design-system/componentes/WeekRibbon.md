La cinta de la semana: siete barras, de lunes a domingo, cada una las horas de un día con su tiempo extra encima (Asistencia:
la fila de cada persona en el resumen y el reporte, la semana de la persona, los horarios, el portal y la tableta). La parte
de arriba de una barra son 12 h; un día que las pasa pinta su extra en rojo.

**Recibe:** `days` (`{ worked, overtime }` en minutos, y `absent` en un día de vacaciones o permiso), `size` (`sm` en una
fila de tabla, `md` en una tarjeta), `labeled` (la inicial de cada día bajo su barra, donde la cinta se lee sola) y `tips`
(lo que dice cada barra, de `ribbonTips`).

- En el jade de las gráficas; el extra en `risk-medio` y, pasando 12 h, en `risk-muy-alto`. Un día fuera sin horas lleva
  contorno discontinuo: no es un día sin horas.
- Sin `tips` es una imagen con una sola descripción de la semana. Con `tips` cada barra se enfoca y dice su día al pasar el
  cursor y al enfocarla («Lunes · 8 h trabajadas»), con el anillo de foco; la cinta pasa a ser un grupo.
- Los colores los explica `WeekRibbonLegend`, una vez por pantalla.

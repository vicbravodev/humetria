# Decisiones

Una línea por decisión importante, con el porqué frente a la personalidad: clara, cercana y rigurosa (`PRODUCT.md`); cálida como una psicóloga, moderna como una startup.

## Color

- **Un solo acento jade (`primary`).** Una sola voz de color se siente segura y enfocada; dos acentos empezarían a parecer un tablero colorido.
- **Neutros con tinte jade derivado de `#14211F`.** El gris puro se siente corporativo y frío; un tinte casi imperceptible da calidez sin que se note como color.
- **Fondo `#FBFDFC` y tarjetas blancas.** Casi blanco y luminoso como una startup, sin el blanco clínico total que se siente a consultorio.
- **Texto sobre jade oscuro en modo oscuro (`#0F1716` sobre `#3CCFBD`).** Mantiene 9.4:1 sin apagar el acento; el blanco sobre un jade luminoso no pasaría AA.
- **Rojo de error terracota (`#B0463C` / `#EC8F84`).** Señala sin gritar; un rojo puro rompería la calma que necesita alguien contestando sobre su estrés laboral.
- **`border` decorativo y `input` ≥ 3:1 por separado.** Las tarjetas se ven ligeras y los campos se encuentran sin esfuerzo, sin forzar bordes oscuros en todas partes.
- **Gráficas en jade + dos neutros cálidos.** Las series se distinguen por valor y no por arcoíris, así el reporte se ve serio sin parecer gris.

## Escala de riesgo

- **Jade → arena → terracota, todo desaturado.** Comunica gravedad sin el semáforo saturado que se siente alarmista o infantil.
- **Medidor de 5 segmentos + etiqueta + color.** Tres señales redundantes: se lee en impresión en blanco y negro, con daltonismo y sin leer la leyenda.
- **Etiquetas con fondo tintado, no sólido.** Un bloque sólido de terracota en una tabla grita; el tinte informa con tranquilidad.

## Tipografía y forma

- **Solo Figtree 400/500/600.** La misma letra del logotipo: geometría amable y moderna, sin pesos pesados que suenen a anuncio.
- **Cuerpo de 16 px y encuesta en 18–20 px.** Legible para personas de planta con poca práctica digital, en cualquier celular.
- **Radio base de 10 px.** Eco de los remates redondos del símbolo: amable sin llegar a lo burbujeante e infantil.
- **Profundidad en dos niveles (`shadow-raised` y `shadow-float`).** Sin capas todo se leía al mismo nivel y se veía plano; el panel levantado sobre el marco ordena la vista como en las herramientas modernas, sin volver a las sombras pesadas.
- **El informe sí se anima al abrir.** Es el entregable que RH presenta: ver crecer las barras desde el eje enseña a leer la gráfica divergente; se hace una sola vez y nunca con movimiento reducido ni en papel.
- **Movimiento corto con curvas fuertes.** Responder al toque en menos de 300 ms se siente rápido y vivo; las curvas débiles o el rebote se sienten lentos o infantiles.
- **La página se centra y llena hasta 1440 px.** Las pantallas se dibujaron sobre un lienzo de 1440 px, donde un tope de 1180 px llenaba el marco; en un monitor grande ese mismo tope dejaba medio panel vacío y pegado a un solo lado. Un tope único de 1440 px, centrado y puesto en el layout, aprovecha la pantalla sin estirar tablas y barras hasta que cuesta seguirlas con la vista.
- **Sidebar plegable a íconos.** RH gana espacio para tablas y reportes sin perder la navegación; el nombre vuelve como tooltip.
- **Tema siempre visible.** Quien trabaja de noche o comparte pantalla cambia de modo sin buscarlo en ajustes.
- **Foco sólido de 2 px con separación.** Visible en ambos modos para quien navega con teclado, y discreto porque usa el mismo jade.

## Panel de RH

- **Máximo 3 KPIs por pantalla.** Control total sin saturar: cada número tiene una nota que dice qué hacer con él.
- **Una tarjeta por campaña con avance, estado y una sola siguiente acción.** RH ve de un vistazo qué falta y no tiene que pensar el siguiente paso.
- **Activas en tarjetas y cerradas en tabla, separadas.** Lo vivo recibe atención y lo terminado queda como archivo consultable.
- **Muestra completa en `chart-3`, no en verde.** Se nota que terminó sin introducir otro color al sistema.
- **El panel tutea.** Es una herramienta de trabajo moderna y cercana para RH y consultores.

## Encuesta del trabajador

- **La encuesta trata de “usted”.** Coincide con el texto oficial de las guías y da el respeto que espera el personal de planta; mezclar “tú” y “usted” confundiría.
- **“Confidencial” en la cabecera, aviso al inicio y recordatorio al pie.** La confianza es la condición para contestar con honestidad; se repite sin dramatismo.
- **Opciones como filas completas de 56 px.** Fáciles de tocar con el pulgar y difíciles de equivocar, sin círculos diminutos.
- **La opción elegida lleva borde de 2 px, fondo `accent` y peso 500.** Se confirma la elección con tres señales, no solo con un punto de color.
- **“Siguiente” explícito; nunca avanza solo.** La persona mantiene el control y puede corregir; el avance automático genera ansiedad y errores.
- **Una pregunta por pantalla en móvil, hasta 3 en escritorio.** Concentración en celular y menos clics en computadora, siempre dentro de la misma sección.
- **Progreso por sección, no un porcentaje global.** “Sección 1 de 8” se siente alcanzable; un 4 % se siente eterno.
- **La instrucción de sección en un bloque `accent`.** Separa “cómo contestar” de “qué contestar” con un fondo suave, sin iconos ni alertas.

## White label

- **La empresa cambia el logo y el acento (2026-11-25, decisión del dueño; antes solo el logo).** Donde hubiera un logo de Humetría va el de la empresa (panel, encuesta, reportes, correos); sin logo, sus iniciales y nombre. El acento pasa por `BrandPalette`, que lo ajusta hasta cumplir 4.5:1: ningún cliente puede romper la accesibilidad. Se carga en la consola de superadmin («Logo y color»).
- **Humetría como sello gris “hecho con” a 16 px.** El consultor es el protagonista frente a su cliente y Humetría acompaña con discreción.

## Acabado fino y movimiento (2026-11-28, decisiones del dueño tras `auditoria-ui-ux.md` y `auditoria-motion.md`)

- **Escala tipográfica cerrada.** 12 → 13 y 22 → 20 o 24 según el caso; 17 y 26 quedan como los tokens `lead` y `title-portal` de la ronda de decisiones de #182 (2026-11-29, al unir las dos ramas); un test prohíbe tamaños fuera de la escala.
- **Espacio en retícula de 4.** 18 → 16 o 20, 22 → 24 (tarjetas con los 24 px de la regla); se conservan 15/11/9, que compensan bordes de 2 px.
- **Mayúsculas con +0.06 em** (`caps`), y los encabezados de tabla en mayúsculas, como ya decía `DESIGN.md`; el `caption` en minúsculas conserva el +0.02 em de su token (#182).
- **Ícono en botones:** 16 px en `default` y `sm`, 20 px en `lg`.
- **El error de un campo lleva ícono:** no depende solo del color (WCAG 1.4.1).
- **Cerrar un formulario con cambios pregunta** «¿Descartar los cambios?»; sin cambios cierra directo.
- **Tooltips:** el primero espera 300 ms; los siguientes aparecen al instante.
- **«Deshacer» en los avisos** de las acciones reversibles principales (archivar o quitar en intervenciones, empleados y documentos), en lugar de confirmar antes; lo irreversible sigue detrás de un diálogo.
- **El ancho de 1240 px es un punto de corte con nombre;** nada usa `min-[1240px]` suelto.
- **Se revisa también a 320 px** (WCAG 1.4.10), además de 375, 768, 1024, 1350 y 2000.
- **Los diálogos nacen de su botón:** un desplazamiento sutil desde el disparador en todos; «Lanzar campaña» prueba la transformación completa del botón en el diálogo (View Transitions).
- **El indicador de pestaña se desliza** con el resorte `glide`, sin rebote y en ≤ 350 ms; la ficha de la landing usa el mismo.
- **Sin rebote en la landing** (`reveal-pop` sale).
- **Hoja inferior arrastrable propia, con Motion,** para el portal en celular; Vaul está sin mantenimiento.
- **Humi flota solo en la landing y en estados vacíos.**
- **Motion se carga diferido, con un solo proveedor** en lugar de seis.
- **La encuesta desliza de lado entre preguntas,** solo después del toque en «Siguiente»; nunca avanza sola y respeta movimiento reducido.
- **Duraciones con nombre, obligatorias por test.**
- **Las cifras cuentan** cuando cambian por tu acción y también al abrir un tablero (rápido, con cifras tabulares y sin animación con movimiento reducido).

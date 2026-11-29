Cabecera de reporte white label: el sello “hecho con humetría”, la norma y la guía, el título y la ficha.

**Recibe:** el informe (`NomReport`): empresa, centro, guía, número de reactivos, periodo, participación y responsable.

Lo pinta `components/results/report-header.tsx`.

- El sello va arriba a la derecha a 16 px, en gris `#6B7472` (blanco sobre fondo oscuro). Arriba a la izquierda va `CompanyMark`: el logo de la empresa (48 px de alto máximo) o sus iniciales.
- La línea de la norma (`NOM-035-STPS-2018 · Guía de referencia II · Numeral 7.7`) va en `caption` color `primary`; el título en `report-title` (44/52), el paso de lo que se imprime: solo lo comparte el cartel impreso (`PosterPage`).
- La ficha (periodo, cuestionarios, instrumento, elaboró) va en estilo `caption` + `body-strong`, entre dos divisores; lo que falta capturar va en `muted-foreground`.
- La empresa cambia su logo y su acento (white label, ajustado por `BrandPalette`); tipografía y disposición no se tocan.

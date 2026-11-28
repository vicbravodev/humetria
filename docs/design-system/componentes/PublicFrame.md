Marco de toda página que se abre sin cuenta (`components/public-frame.tsx`): las encuestas de NOM-035 y de clima y pulso, el canal de denuncias, la página de las personas de cada centro y el enlace que no abre. Es el único: ninguna página pinta su propio marco público (`tests/Unit/DesignSystemReuseTest.php`). El portal de la persona usa `PersonFrame`.

**Recibe:**

- `company`: el nombre que dice la marca mientras la empresa no tiene logo (la página pone su respaldo: «Evaluación», «Encuesta», «Quejas y denuncias»). Sin `company` no hay encabezado: la página no nombra empresa (`disclosure-public/inactive`).
- `onBack`: «Atrás» a la izquierda; la marca pasa a la derecha y «Confidencial» queda solo para el lector de pantalla.
- `progress`: lo que se queda pegado bajo el encabezado («Paso N de 4» y su barra).
- `actions`: los botones de la pantalla, pegados abajo, el principal primero.
- `centered`: la pantalla es un estado y va centrada en el espacio libre.
- `aside`: en lugar de «Confidencial», para una página que no recoge nada y no tiene qué guardar en confidencia: la
  página de las personas de cada centro (`disclosure/workers-shell`), con «Otro centro» a la derecha o nada (`null`).
- `children`: el contenido; la encuesta pone dentro el progreso por sección, la instrucción y una o más `SurveyQuestion`.

**Medidas:** encabezado de 60 px (crece si el texto va al 200 %), pegado arriba; `CompanyMark` a 40 px de alto (`h-10`): a 32 px un logo real se leía muy chico en el celular; candado y «Confidencial» en `primary`; al pie el sello «hecho con humetría» a 16 px.

En la encuesta:

- Móvil: una pregunta por pantalla. Escritorio: hasta 3 preguntas de la misma sección por página.
- El progreso cuenta por sección (“Sección 1 de 8 · 1 de 9 respondidas”), no un porcentaje global que avanza lento.
- Botón “Siguiente” grande y a la derecha; “Anterior” en `ghost`. Las respuestas se guardan en cada paso.
- La encuesta trata de “usted”, como las guías oficiales.

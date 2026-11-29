Grupo de opciones excluyentes en formularios del panel. En la app no hay un `RadioGroup` de shadcn: son radios nativos
dentro de una de estas piezas de `components/humetria/`, así las flechas se mueven entre ellos y el formulario los envía
tal cual.

- **`OptionCardGroup`**: las opciones de un formulario del servidor como tarjetas bajo su leyenda. Radio para una
  (`type="radio"`, por omisión) o casilla para varias (`type="checkbox"`, con `name` como `items[]`). Se deja al formulario
  con `defaultValue` (un valor o una lista) o se controla con `value` y `onChange`. Cada opción lleva `label` y, si hace
  falta, `hint` (una línea debajo) y `disabled`. `columns` (1, 2 o 3 desde `sm`), `legendHidden` cuando la página ya hace
  la pregunta, `error` debajo de las tarjetas (el grupo queda inválido y lo señala con `aria-describedby`) y `className` para colocar el grupo (una altura máxima con scroll).
- **`OptionCard`**: una tarjeta suelta, para lo que no es una lista simple: una casilla sola («El área está señalizada»),
  pastillas en fila (`className="inline-flex"`), tarjetas de una escala con sus puntos (`className="flex-col"`), el tema
  de la cuenta con su miniatura (`hideInput`, `flex-col`), o
  «Otro» con su número (la periodicidad de NOM-037: radios sin `value` y el número en un campo oculto). Recibe `type`,
  `name`, `value`, `checked` o `defaultChecked`, `onChange(checked)`, `disabled`, `hint`; `hideInput` cuando la tarjeta
  misma es el control (el radio solo se lee en voz alta); `compact` para tarjetas angostas en fila (12 px a los lados en
  lugar de 16); `test` para su `data-test`. `className` solo coloca la tarjeta: nunca su estado elegido.
- **`OptionRows`**: filas de 52 px de una pregunta de un flujo (`FlowAnswer`), radio para una opción o casilla para varias.
- **`ChoiceField`**: tarjetas controladas para una lista corta y fija; grande, su leyenda es la pregunta de la página.
- **`PillChoice`**: pastillas en fila para una pregunta corta (Sí / No). La elegida va en 500 sin cambiar de ancho:
  una copia invisible del texto en 500 reserva su lugar (`SteadyText`, de `components/humetria`), así elegir no empuja a las
  vecinas. Toda pieza de ancho libre que cambia de peso al elegirse usa `SteadyText`. `legendHidden` cuando la página ya hace la
  pregunta (un título arriba) y la leyenda solo se lee en voz alta; `size="portal"` en el portal: pastillas de 48 px a
  16 px que se reparten la fila desde `sm` y se apilan en el celular («Acepto / No acepto» del consentimiento de NOM-037).
- **`LevelControl`** (`components/tenancy/level-control.tsx`): el nivel de acceso de un área en un rol («Sin acceso · Ver
  · Administrar»), columnas iguales en un grupo de 44 px. El nivel elegido, también «Sin acceso», es la opción elegida
  de abajo (2 px en `primary` hacia dentro, `accent` y 500); el grupo no recorta, así su foco queda 2 px afuera y no se
  confunde con ese borde.

- La elegida cambia su borde a 2 px en `primary`, su fondo al acento y su texto a 500; el área táctil mide 44 px o más.
- El estilo de la tarjeta elegida vive en `lib/option-card.ts` y solo lo usan `OptionCard` y `OptionCardGroup`. Fuera de
  `components/humetria` no se escribe un `has-checked:border-primary`: `DesignSystemReuseTest` lo impide.
- En la encuesta no uses estas piezas: usa `SurveyQuestion`, con filas grandes.

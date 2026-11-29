Label con mensaje de error asociado a un control; reemplaza al `FormItem`/`FormLabel`/`FormMessage` de shadcn. Para un campo de texto es `FormField` (`components/form-field.tsx`: `name`, `label`, `prefix` opcional, `error`, `hint` y `optional`); para otros controles, `Label` de shadcn más `InputError` (`components/humetria/input-error.tsx`).

- El label va siempre visible arriba del control; nunca uses el placeholder como label.
- El error aparece debajo, en `destructive`, con texto que dice cómo corregir (“Escribe un correo válido, por ejemplo…”), no solo qué falló.
  Lo antecede el ícono de alerta (`CircleAlert`) de 16 px, `aria-hidden` y centrado en la primera línea: el error no depende solo
  del color (WCAG 1.4.1).
- Con error, el control recibe `aria-invalid` y un borde `destructive` de 2 px; el mensaje se enlaza con `aria-describedby`.
- Valida al salir del campo o al enviar, nunca mientras la persona escribe.
- La ayuda va con `hint`: texto `caption` en `muted-foreground` bajo el control, que no desaparece al escribir y se lee con el
  campo (`aria-describedby` junto al error). Un campo que se puede dejar vacío lleva `optional`: «(opcional)» junto al label,
  en `muted-foreground`. La marca vive en un solo lugar, `ui/label.tsx`: `optional` en `Label` (y en `FormField` y las piezas
  que lo envuelven) para un `Textarea`, `DatePicker`, `Combobox`, `Select` o archivo, y `OptionalMark` junto a la leyenda o el
  título que nombra un campo. Nunca «(opcional)» escrito a mano; un `Label` sobre un `Input` suelto es un `FormField`. Ni la ayuda ni «Opcional» van en el placeholder: el placeholder es solo un ejemplo.

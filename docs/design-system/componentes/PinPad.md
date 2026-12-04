El PIN de seis números de una persona en una tableta que comparten todos (Asistencia › la tableta del centro, «Sin teléfono»,
criterio 5.5 de jornada). La persona lo escribe sin que la tableta muestre ni guarde los números.

**Recibe:** `label` (para qué es, a un lector de pantalla: «Su PIN», «Elija su PIN»), `busy`, `onComplete(pin)` y `onCancel`.

- Seis casillas de `ui/input-otp`, sueltas como las del código de un solo uso, de 56 px de alto: cada número escrito es un
  punto de 12 px en `foreground`, nunca el número. El campo es una contraseña que el navegador no ofrece guardar
  (`type="password"`, `autoComplete="off"`).
- Teclado propio de 3 × 4 teclas `outline` de 64 px (1–9, «Borrar», 0, «Cancelar» en `ghost`), para que el teclado de la
  tableta no tape la pantalla (`inputMode="none"`); un teclado físico sigue escribiendo.
- Sigue solo al sexto número: es la única pieza del flujo que avanza sin que se toque un botón. «Borrar» quita el último.
- Empieza en blanco cada vez que aparece (una `key` por propósito: escribir, elegir, repetir) y no guarda nada fuera de la
  memoria de la página.
- Un lector de pantalla oye cuántos números van («3 de 6 números»), nunca cuáles.
- Cabe entero, con su título y su línea de ayuda, en una tableta de 1024 × 768 sin desplazar.

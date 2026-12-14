# Lienzos de diseño

Detalla «Pantalla nueva o rediseño: primero el diseño, aprobado» (CLAUDE.md, «Design system»). Todo diseño nuevo o
rediseño es una **página nueva en el lienzo de su producto**, nunca un artefacto suelto.

## Dónde viven

- En los artefactos de Claude del dueño, carpeta «Humetría > Diseño», tipo Design. Se buscan por su título exacto y no se
  crea otro lienzo para lo mismo:
  - «Humetría — Panel de administración»: el panel (`/admin`), de la empresa y de la plataforma.
  - «Humetría — Landing y marketing»: `/` y sus páginas públicas.
  - «Humetría — App móvil»: la app nativa (su regla vive en el repo `humetria-app`) y, en su página del portal web, el
    portal de la persona (`/me/{slug}`), la encuesta y el kiosco, que se construyen aquí.
- Lo que no cabe en ninguno se le pregunta al dueño antes de crear otro lienzo.
- Los lienzos se nombran por su título: ningún enlace ni identificador suyo entra al repo ni a los PR.

## Qué guarda un lienzo, y nada más

- **La primera página, «Índice»:** una línea por página con su nombre, su fecha, qué pantallas tiene y si está vigente o
  reemplazada (y por cuál). Con él una sesión sabe qué página abrir cuando el dueño pide algo concreto.
- **Una página por cambio:** el antes y el después lado a lado, la fecha del cambio y notas tipo post-it con las
  decisiones (qué se aprobó, qué se descartó y por qué).
- Nada más: ni borradores, ni capturas sueltas, ni textos largos, ni pruebas. Mientras el dueño decide, las opciones viven
  en la página nueva; al aprobar se queda la elegida y un post-it dice qué se descartó.
- Las páginas de antes de esta regla (por área, sin fecha en el nombre) son la base: el índice da su fecha.

## Agregar un diseño

1. Abrir el lienzo del producto y leer el índice. El antes es la pantalla como está hoy en la app, no un diseño viejo.
2. Página nueva «Área — AAAA-MM-DD» (p. ej. «Gastos — 2026-12-14»): antes y después con los estados que pide CLAUDE.md
   (vacío, con datos, error, celular y escritorio), la fecha y los post-its.
3. La página anterior del área no se borra: un post-it la marca «Reemplazada por "Área — AAAA-MM-DD"».
4. El índice se actualiza en el mismo cambio: una página que no está en el índice no está terminada.
5. El dueño aprueba en el lienzo. Al construir, el después se pone al día con lo construido.

- El lienzo usa el design system real: `DESIGN.md`, `docs/design-system/` y las piezas de `components/humetria/` y
  `components/ui/`. Si el lienzo y la app chocan, manda la app (`docs/design-system/design-system.md`).
- El PR nombra el lienzo y la página por su título.

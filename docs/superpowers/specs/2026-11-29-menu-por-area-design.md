# Menú del panel por área de RH y bandeja de Pendientes — diseño

Fecha: 2026-11-29 · Diseño aprobado: https://claude.ai/artifact/PQ4CQWau2kuC1Y4YtPcPT4 (pantallas «Propuesta — panel con
Pendientes» y «Propuesta — con los módulos que vienen»).

## Por qué

El menú del panel agrupa las herramientas como las vende la landing («Cumple la norma», «Escucha a tu gente», «Ordena tu
operación»). Funciona con lo que hay hoy, pero no escala hacia lo que Humetría quiere ser (una plataforma completa de RH,
al estilo de Runa): con nómina, prestaciones, desempeño o capacitación no hay forma limpia de decidir en qué familia van,
«Ordena tu operación» se vuelve un cajón de sastre y la vida de una persona (reclutamiento → ingreso → empleado →
organigrama → compensación) queda repartida en tres grupos. Quien usa el panel busca por área de RH, no por argumento de
venta. Además, lo que espera respuesta (solicitudes, correcciones, casos) vive escondido dentro de cada herramienta.

Éxito: cualquier pantalla se encuentra por su área sin pensarlo, cada módulo futuro tiene un lugar obvio, y lo que me toca
hoy está en un solo lugar.

## Metas

1. Reagrupar el menú del panel de una empresa por área de RH (estructura abajo).
2. Una bandeja **Pendientes**: una fila por cada pendiente que la persona puede resolver, de todas las herramientas,
   paginada, con filtro por herramienta y conteo; cada fila lleva a la pantalla donde se resuelve.
3. Submenús de herramienta solo con lo de uso diario; sus ajustes y políticas viven en Configuración › Por herramienta.
4. Todo lo que hoy repite las familias dentro del panel se mueve junto (migas, barra del celular, roles y permisos,
   Configuración › Por herramienta, página de inicio por rol, ⌘K).

## No metas

- La landing y las páginas públicas de cada herramienta no cambian: siguen vendiendo por familias (`landing-families.ts`,
  `app/Http/ToolContent/*`, tokens `family-*`).
- No cambian los grupos de la consola de Humetría (Clientes, Consola, Ventas, Plataforma) ni el menú de quien solo atiende
  quejas.
- No se agregan módulos nuevos; los «Próximo» del diseño solo muestran dónde caerían.
- No cambia qué puede abrir cada rol: solo dónde está.

## Anti-metas (fallaría aunque funcione)

- Que la bandeja muestre algo que hoy ese rol no ve, o exponga contenido de una queja, quién denunció o una respuesta
  anónima.
- Que quede medio panel con las familias viejas y medio con los grupos nuevos.
- Que la bandeja sea lenta o haga N+1 por cada módulo en cada página (el conteo del menú se pide en todas).

## Estructura del menú (empresa)

```
(sin título)   Panel · Pendientes (con conteo)
Personas       Empleados · Organigrama · Ingresos · Accesos
Talento        Reclutamiento
Tiempo         Asistencia · Vacaciones
Pagos          Compensación · Gastos
Cumplimiento   NOM-035 · NOM-037 · Ley Silla
Escucha        Clima · Pulso · Encuestas · Quejas
Empresa        Centros de trabajo · Configuración
```

- Llaves de grupo (código, inglés): `main`, `people`, `talent`, `time`, `pay`, `compliance`, `listening`, `company`.
- Cada entrada conserva hoy sus reglas de visibilidad (permiso, módulo contratado, sindicato). Un grupo sin entradas no se
  muestra. Un sindicato ve lo suyo con los mismos grupos (p. ej. Agremiados en Personas, Compensación en Pagos).
- Un sindicato y quien solo atiende quejas no cambian: Pendientes aparece solo si hay una fuente para esa persona, y el
  menú de quien solo atiende quejas sigue siendo sus Casos.
- Pendientes aparece solo si el rol puede resolver al menos un tipo de pendiente (ver abajo).
- Submenús: los hijos de ajustes y políticas de cada herramienta (Vacaciones: Políticas, Configuración, Importar; Gastos:
  Ajustes, Políticas, Catálogos; NOM-037: Configuración; Asistencia: Política; NOM-035: Política y difusión; Quejas: Canal,
  Quiénes atienden; Reclutamiento: Ajustes, Privacidad; Ingresos: Ajustes) se juntan en **una sola entrada «Ajustes»** al
  final del submenú, que abre una página con esos enlaces de esa herramienta. Cada enlace conserva el permiso con el que se
  ve hoy (varios se ven con permiso de lectura: `view_vacations`, `view_attendance`, `view_disclosure`,
  `view_recruitment`, `view_onboarding`), así que ningún rol pierde acceso. Configuración › Por herramienta (solo
  `manage-members`) sigue listando lo mismo para el dueño, agrupado por los grupos nuevos y con las entradas que hoy le
  faltan.

## Bandeja de Pendientes

Ruta `/admin/{tenant}/pending` (nombre `tenant.pending.index`). Encabezado «Pendientes», pestañas por herramienta con su
conteo («Todo» primero), tabla paginada en el servidor: herramienta, qué espera, de quién (o folio), desde/vence, acción.
Estado vacío con siguiente paso («No tienes pendientes. Lo nuevo aparece aquí en cuanto llegue.»).

Tipos de la primera versión, cada uno visible solo para quien hoy puede resolverlo en su herramienta:

| Herramienta | Pendiente | Quién lo ve |
| --- | --- | --- |
| Vacaciones | Solicitud por atender (las que escalaron a RH: «Por atender») | `manage_vacations` |
| Gastos | Solicitud por aprobar (`awaiting_accounting`) y comprobación por revisar (`in_review`); al dueño, lo que nadie de Contabilidad decide | lo que su bandeja de Gastos hoy le pide |
| Asistencia | Corrección por revisar; marca sin conexión por revisar | `manage_attendance` |
| Ingresos | Documentos por revisar | quien revisa expedientes hoy |
| Reclutamiento | Requisición por aprobar; oferta por aprobar; solicitud ARCO por vencer | quien las resuelve hoy |
| Quejas | Caso asignado por acusar recibo | la persona designada (`ComplaintsToAcknowledge`) |
| NOM-037 | Accidente sin revisar | `review-workplaces` (RH, todos los centros; la Comisión, solo los suyos) |
| NOM-035 | Canalización de Guía I pendiente | `view_trauma_screenings` |

**Solo el panel.** La bandeja es de quien trabaja en `/admin` (RH, Contabilidad, el dueño, quien atiende quejas). Los
jefes aprueban vacaciones y gastos en el portal de la persona (`/me/…`, «Mi equipo»), porque un usuario del panel no está
ligado a un empleado; este PR no toca el portal (decisión de Victor).

**Una fila** es lo que la pantalla de revisión de cada herramienta ya trata como una cosa: una solicitud, una corrección,
un expediente con documentos por revisar, un caso. Guía I: una fila por evaluación, sin nombres, como la tarjeta del Panel;
accidentes por centro, como hoy; marcas sin conexión como las agrupa su revisión.

Privacidad: quejas solo con folio, tipo y plazo (como la tarjeta del Panel hoy); Guía I exactamente como la tarjeta del
Panel hoy; nunca respuestas anónimas. Test de props que lo afirma, como toda página que ve RH.

Orden: lo que vence antes primero; sin vencimiento, lo más antiguo primero.

### Cómo se arma (arquitectura)

- Cada módulo expone sus pendientes por contrato público (respeta «otro módulo solo lee por contrato»). Contrato y DTO
  comunes en el Kernel: `App\Contracts\PendingWork` (lo implementa cada módulo, etiquetado en el contenedor) que devuelve,
  para una persona, su conteo y sus filas como `App\Data\PendingItem` (tool, kind, title, subject, detail, since, dueOn,
  href, action). El módulo decide quién ve qué: la bandeja no sabe de permisos de cada herramienta.
- La página vive en `Tenancy` (junto a `DashboardPage`) y une las fuentes, ordena y pagina.
- El Panel conserva su tarjeta de los 5 más urgentes y suma «Ver todos» a Pendientes; idealmente la tarjeta sale de las
  mismas fuentes para no tener dos lógicas.
- Paginación: cada fuente entrega a lo más 200 filas ya ordenadas y la bandeja las une y pagina en memoria, con «Todo» o
  con una herramienta elegida (marca `ponytail:` con el techo; si una fuente lo rebasa, se pagina esa fuente en la base). Sin
  búsqueda de texto: el filtro es por herramienta (se exime en `PaginatedListsTest` con su razón).
- El conteo del menú es una prop diferida (`ResolveTenant` la comparte así): llega en una recarga parcial tras cada
  página, que contesta `AnswerPendingCount`, el último middleware del grupo de la empresa, sin volver a abrir la página
  (ni sus consultas ni su bitácora); los candados de un grupo o ruta anidados (`BlockWhileImpersonating`,
  `AllowAssistant`) corren después y no lo detienen, porque es el conteo de la persona en la empresa. Ninguna página
  paga por las fuentes; cada fuente cuenta con una consulta y una vez por petición.
- Humi al corriente: un lector con los conteos por tipo («tienes 4 solicitudes de vacaciones por atender»), nunca filas
  con personas.

## Lo demás que se mueve junto

- Migas (`*/trail.ts`, `navTrail`): «Tiempo › Vacaciones › …» en vez de «Ordena tu operación › …».
- Barra inferior del celular (`mobile-tabs.ts`): Panel · Pendientes · Más (y Quejas para quien solo atiende casos);
  salen Normas y Operación.
- Roles y permisos (`permission-areas-data.ts`, `permission-areas-hiring.ts`): permisos agrupados con los grupos del menú.
- Configuración › Por herramienta (`settings-tools.ts`): agrupada por los grupos del menú, con las entradas nuevas.
- Página de inicio por rol (`StartRoute.php`): copia el orden nuevo del menú. Como Ingresos va antes que Reclutamiento
  (Personas antes que Talento), quien ve los dos (la plantilla de reclutador) ahora entra a Ingresos.
- ⌘K (`palette-commands.ts`) y su lista por grupos.
- Íconos de grupo en el menú (`familyIcons`): los grupos nuevos no llevan ícono; el ícono va en cada entrada.
- Tests que afirman los textos viejos; `docs/design-system/` (Sidebar, design-system.md) y `DESIGN.md` si aplica.

## Enfoques considerados

1. **Reagrupar por área de RH + bandeja con una fila por pendiente (elegido).** Escala hacia una plataforma completa y
   pone lo urgente primero; requiere un contrato de pendientes por módulo.
2. Reagrupar + bandeja con una fila por tipo («4 solicitudes»). Casi sin backend, pero es la tarjeta del Panel en grande.
3. Mantener las familias de la landing y solo ordenar submenús. Menos cambio, pero no resuelve dónde va nómina ni el
   reparto de la vida de la persona.

Un solo PR con todo (decisión de Victor).

## Decidido por Claude (corregible)

- Ajustes de cada herramienta en una entrada «Ajustes» por herramienta, con el permiso de hoy.
- Qué es una fila, el tope por fuente y Contabilidad con `in_review`, ARCO por vencer.
- Centros de trabajo y Configuración en «Empresa», abajo; Ingresos y Accesos en «Personas».
- Barra del celular: Panel · Pendientes · Más.
- Ruta y llaves en inglés como arriba; contrato en el Kernel.

## Para quien construye

Nombres de clases, forma exacta del DTO, cómo se cachea o difiere el conteo, y el estado vacío dentro de las piezas del
design system.

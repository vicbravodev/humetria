Navegación lateral del panel de RH; usa el `Sidebar` de shadcn con los tokens `sidebar-*`.

Lo pinta `AppSidebar` (`components/app-sidebar.tsx`); los grupos y sus elementos salen de `lib/nav-sections.ts`. El marco completo (barra superior, panel, celular) está en `design-system.md`, «Marcos».

- Arriba va `CompanyMark`: el logo de la empresa (white label) o, sin logo, solo sus iniciales (el nombre ya lo dice `TenantSwitcher`); fuera de una empresa, el de Humetría. Debajo, `TenantSwitcher`, la tarjeta de 56 px de la empresa.
- **Grupos por área de RH** (`lib/nav-groups.ts`, en este orden): el primero sin título (Panel y Pendientes); luego Personas (Expediente, Organigrama, Reclutamiento, Ingresos, Accesos), Tiempo, Pagos, Cumplimiento, Escucha y Empresa y, solo para staff, Consola (o Clientes fuera de una empresa), Ventas y Plataforma. Un grupo sin nada que el rol pueda abrir no aparece. Cada grupo con nombre es `NavGroup`: fila plegable de 44 px con texto 600 y chevron que gira 90° al abrir; cada grupo lleva su ícono en `muted-foreground`, a 20 px (`NAV_GROUP_ICONS`: Personas `Contact`, Tiempo `Hourglass`, Pagos `Wallet`, Cumplimiento `Scale`, Escucha `Ear`, Empresa `Building`), que no repite el de ninguna de sus entradas, y los de la consola conservan el suyo; sus herramientas cuelgan de una guía de 1 px en `sidebar-border`. Empieza abierto si contiene la página actual; plegado, muestra la suma de los contadores en un contador neutro (`sidebar-accent` con texto `sidebar-foreground`), para no competir con la fila activa.
- **Elemento:** 44 px, ícono de 20 px en `muted-foreground`, texto 16 px en 400. **Activo:** fondo `card`, anillo de 1 px en `sidebar-border`, peso 500 e ícono en `sidebar-primary`. Hover en `secondary`, también el de un padre abierto.
- **Pendientes:** la segunda fila del grupo sin título, con lo que espera a la persona en todas sus herramientas; solo aparece si alguna fuente de pendientes le aplica, y lo sabe desde la carga de la página (`pending_inbox`, un booleano que comparte `ResolveTenant`), así que la fila no aparece tarde. Su conteo llega después de la página (prop diferida que contesta `AnswerPendingCount`), así que ninguna página paga por las fuentes; mientras llega el de la siguiente página, la fila conserva el anterior de esa persona y esa empresa.
- **«Ajustes» de cada herramienta:** los ajustes y políticas de una herramienta (Vacaciones, Gastos, Asistencia, Ingresos, Reclutamiento, NOM-035, NOM-037, Quejas) van en una sola página «Ajustes», la última pestaña de esa herramienta, que abre `/admin/{tenant}/settings/tools/{tool}` con los enlaces que esa persona puede abrir (`ToolSettings`).
- El contador de un elemento (evaluaciones en curso, Pendientes) va a la derecha, en `primary` sobre `accent` (`SidebarMenuBadge`).
  Todos los contadores (el de una fila, el de una familia plegada y el de una pestaña de
  `CountTabs`) salen de `counterClass` (`lib/counter.ts`): un círculo de 20 px que crece con su cifra, en `caption` con
  cifras tabulares, con la forma de `countPill` (`lib/count-pill.ts`): círculo con una cifra y, con dos o más, píldora
  que suma la franja de su curva (`pill-5 pill-pad-1.75`); ninguno se copia a mano (`SidebarTest`).
- En escritorio es el marco de la app (`variant="inset"`): la página va en un panel con radio `radius-xl`, borde `sidebar-border` y `shadow-raised`.
- Se pliega a sus íconos (`collapsible="icon"`) con el botón de la barra superior del panel o con ⌘B (Ctrl+B); recuerda el estado en la cookie `sidebar_state`. Plegado, cada elemento conserva su área de 44 × 44 px y su nombre aparece como tooltip; los títulos de grupo y `NextObligationCard` se ocultan.
- Al pie, `NextObligationCard` (con una evaluación en curso) y `NavUser`, la fila de la cuenta que abre su menú hacia arriba.
- En una pantalla de 900 px de alto o menos (desde `md`), las filas se aprietan a 36 px a la vista; su área táctil sigue en 44 px (`touch-hit`).
- En el celular la navegación principal es `MobileTabBar` abajo (Panel · Pendientes · Más; Quejas en lugar de Panel y Pendientes para quien solo atiende casos); el sidebar solo se abre como `Sheet` desde «Más».

### Dos niveles, sin submenú

El menú tiene dos niveles: grupo y herramienta. Una herramienta con páginas propias (`NavItem.children`, como NOM-037) es una sola fila que se enciende en cualquiera de sus páginas y abre la primera; sus páginas son pestañas bajo el título de la página (`PageTabs`, en `Tabs.md`). No hay `SidebarMenuSub` en el menú (`SidebarTest`).

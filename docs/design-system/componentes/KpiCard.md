Indicador clave: etiqueta, cifra y una nota de contexto. Es la pieza única para toda cifra grande del panel, el portal y el informe.

Decidido el 2026-11-26 (`auditoria-2026-11-26.md`, Ola 1): se construye `KpiCard` en `components/humetria/` con el token `text-kpi`. Ya está en el código (`components/humetria/kpi-card.tsx`): `ReportKpi` (`components/results/report-kpi.tsx`), `OverviewCard` (`components/tenancy/overview-card.tsx`), el resumen de vacaciones y el reporte de asistencia la usan; las cifras que viven en otra pieza van en `text-kpi`.

- Props: `label` (la etiqueta), `value` (la cifra como se lee; un nodo, para que el informe cuente en pantalla y muestre la cifra final en papel), `note` (la nota), `meter` (una barra justo bajo la cifra) y `children` (lo que sigue a la nota: un desglose, el enlace a la lista). `className` y `style` dejan al informe poner su entrada (`animate-report-rise` y su retraso).

- Etiqueta en `caption`, cifra en `kpi` (32/40, 600, −0.01em, `tabular-nums`) y una nota en `small`.
- Máximo 3 por pantalla: el panel informa, no satura.
- La nota explica el número (“1 cierra esta semana”); evita las flechas de tendencia verdes o rojas.

Indicador clave: etiqueta, cifra y una nota de contexto. Es la pieza única para toda cifra grande del panel, el portal y el informe.

Decidido el 2026-11-26 (`auditoria-2026-11-26.md`, Ola 1): se construye `KpiCard` en `components/humetria/` con el token `text-kpi`. Hasta entonces cada módulo arma su cifra (de 28 a 48 px); `ReportKpi` (`components/results/report-kpi.tsx`) y `OverviewCard` (`components/tenancy/overview-card.tsx`) pasan a usarla.

- Etiqueta en `caption`, cifra en `kpi` (32/40, 600, −0.01em, `tabular-nums`) y una nota en `small`.
- Máximo 3 por pantalla: el panel informa, no satura.
- La nota explica el número (“1 cierra esta semana”); evita las flechas de tendencia verdes o rojas.

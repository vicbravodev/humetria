/** The tools of Pendientes in the order of the menu, with the name each tab and row shows. */
const TOOLS: { tool: string; label: string }[] = [
    { tool: 'vacations', label: 'Vacaciones' },
    { tool: 'expenses', label: 'Gastos' },
    { tool: 'attendance', label: 'Asistencia' },
    { tool: 'onboarding', label: 'Ingresos' },
    { tool: 'signups', label: 'Solicitudes de alta' },
    { tool: 'recruitment', label: 'Reclutamiento' },
    { tool: 'complaints', label: 'Quejas' },
    { tool: 'telework', label: 'NOM-037' },
    { tool: 'screenings', label: 'Guía I' },
    { tool: 'channels', label: 'Canales' },
];

export type PendingTab = {
    /** null for «Todo». */
    tool: string | null;
    label: string;
    count: number;
    active: boolean;
};

/** The name of a tool («Vacaciones», «Guía I»); its key when it is none of the inbox's. */
export function pendingToolLabel(tool: string): string {
    return TOOLS.find((known) => known.tool === tool)?.label ?? tool;
}

/** «Todo» with what waits in every tool, then a tab for each tool that applies to the person, in the menu's order. */
export function pendingTabs(
    counts: Record<string, number>,
    chosen: string | null,
): PendingTab[] {
    const total = Object.values(counts).reduce((sum, count) => sum + count, 0);

    return [
        { tool: null, label: 'Todo', count: total, active: chosen === null },
        ...TOOLS.flatMap(({ tool, label }) => {
            const count = counts[tool];

            return count === undefined
                ? []
                : [{ tool, label, count, active: chosen === tool }];
        }),
    ];
}

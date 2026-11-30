/** The states of an application of a survey (ApplicationStatus). */
export type ApplicationStatus = 'draft' | 'scheduled' | 'open' | 'closed';
export type EntryChannel = 'roster' | 'open_link';

type BadgeVariant = 'success' | 'secondary' | 'outline';

const STATES: Record<
    ApplicationStatus,
    { label: string; variant: BadgeVariant }
> = {
    draft: { label: 'Borrador', variant: 'secondary' },
    scheduled: { label: 'Programada', variant: 'secondary' },
    open: { label: 'Abierta', variant: 'success' },
    closed: { label: 'Cerrada', variant: 'outline' },
};

export function applicationState(status: ApplicationStatus): {
    label: string;
    variant: BadgeVariant;
} {
    return STATES[status];
}

export function entryLabel(entry: EntryChannel): string {
    return entry === 'open_link' ? 'Enlace abierto' : 'Por plantilla';
}

/** How many answered an application: by roster against who was invited; before it opens, nothing yet. */
export function answersLine(application: {
    status: ApplicationStatus;
    answered: number;
    invited: number | null;
}): { value: string; label: string } {
    if (application.status === 'draft') {
        return { value: '—', label: 'sin lanzar' };
    }
    if (application.status === 'scheduled') {
        return { value: '—', label: 'aún no abre' };
    }
    if (application.invited !== null) {
        return {
            value: String(application.answered),
            label: `de ${application.invited} contestaron`,
        };
    }

    return {
        value: String(application.answered),
        label: application.answered === 1 ? 'respuesta' : 'respuestas',
    };
}

/** The state beside the title of a survey: how many of its applications take answers now; null when none. */
export function openApplicationsLabel(open: number): string | null {
    if (open === 0) {
        return null;
    }

    return open === 1 ? '1 abierta' : `${open} abiertas`;
}

export function sharedFact(people: number): string {
    if (people === 0) {
        return 'Sin compartir';
    }

    return `Compartida con ${people} ${people === 1 ? 'persona' : 'personas'}`;
}

/** What a person who sees the survey may do with it. */
export function personRole(person: {
    creator: boolean;
    manages: boolean;
}): string {
    const may = person.manages ? 'puede gestionarla' : 'puede verla';

    return person.creator
        ? `La creó · ${may}`
        : may.charAt(0).toUpperCase() + may.slice(1);
}

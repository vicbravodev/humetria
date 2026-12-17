import type { BadgeVariant, CurpReading } from '@/types';

/** How the reading of a «CURP» document reads in its window: what was read, against what is on file, and what to do. */
export type CurpReadingView = {
    title: string;
    badge: { label: string; variant: BadgeVariant };
    /** The CURP read, in large type; null when nothing was. */
    curp: string | null;
    text: string;
    /** The button that saves the CURP read as the person's; null when there is nothing to save. */
    action: string | null;
};

const READ = 'CURP leída del PDF';

/** The reading as whoever reviews the documents sees it: nothing changes on its own, they decide. */
export function curpReadingView(
    reading: CurpReading,
    person: string,
): CurpReadingView {
    switch (reading.state) {
        case 'new':
            return {
                title: READ,
                badge: { label: 'Sin CURP registrada', variant: 'warning' },
                curp: reading.curp,
                text: `${person} aún no tiene CURP registrada. Pasa el dígito verificador. Al guardarla, el registro de jornada ya la lleva.`,
                action: 'Guardar como su CURP',
            };
        case 'matches':
            return {
                title: READ,
                badge: {
                    label: 'Coincide con la registrada',
                    variant: 'success',
                },
                curp: reading.curp,
                text: `Es la misma que tiene registrada ${person}. No hay nada que hacer.`,
                action: null,
            };
        case 'differs':
            return {
                title: READ,
                badge: { label: 'No coincide', variant: 'destructive' },
                curp: reading.curp,
                text: `La registrada es ${reading.recorded ?? ''}. Revisa con ${person} cuál es la correcta antes de aceptar el documento; nada se cambia solo.`,
                action: 'Usar la del PDF',
            };
        default:
            return {
                title: 'No se leyó la CURP',
                badge: {
                    label:
                        reading.state === 'photo'
                            ? 'Es una foto'
                            : 'PDF sin texto',
                    variant: 'secondary',
                },
                curp: null,
                text: `Solo se lee la CURP de un PDF con texto, como el que descarga el sitio de RENAPO. ${person} la escribe en su portal, o tú en su ficha.`,
                action: null,
            };
    }
}

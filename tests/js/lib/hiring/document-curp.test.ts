import { describe, expect, it } from 'vite-plus/test';
import { curpReadingView } from '@/lib/hiring/document-curp';

const read = 'HEOL980512MQTRRC04';

describe('curpReadingView', () => {
    it('offers to save a CURP the person does not have yet', () => {
        expect(
            curpReadingView(
                { documentId: 'd', state: 'new', curp: read, recorded: null },
                'Mariana Torres',
            ),
        ).toEqual({
            title: 'CURP leída del PDF',
            badge: { label: 'Sin CURP registrada', variant: 'warning' },
            curp: read,
            text: 'Mariana Torres aún no tiene CURP registrada. Pasa el dígito verificador. Al guardarla, el registro de jornada ya la lleva.',
            action: 'Guardar como su CURP',
        });
    });

    it('says there is nothing to do when it matches', () => {
        expect(
            curpReadingView(
                {
                    documentId: 'd',
                    state: 'matches',
                    curp: read,
                    recorded: null,
                },
                'Mariana Torres',
            ),
        ).toEqual({
            title: 'CURP leída del PDF',
            badge: { label: 'Coincide con la registrada', variant: 'success' },
            curp: read,
            text: 'Es la misma que tiene registrada Mariana Torres. No hay nada que hacer.',
            action: null,
        });
    });

    it('names the CURP on file when the PDF says another, and changes nothing on its own', () => {
        expect(
            curpReadingView(
                {
                    documentId: 'd',
                    state: 'differs',
                    curp: read,
                    recorded: 'HEOL980512MQTRRC07',
                },
                'Mariana Torres',
            ),
        ).toEqual({
            title: 'CURP leída del PDF',
            badge: { label: 'No coincide', variant: 'destructive' },
            curp: read,
            text: 'La registrada es HEOL980512MQTRRC07. Revisa con Mariana Torres cuál es la correcta antes de aceptar el documento; nada se cambia solo.',
            action: 'Usar la del PDF',
        });
    });

    it('says why nothing was read: a photo, or a PDF without text', () => {
        const unread = {
            title: 'No se leyó la CURP',
            curp: null,
            text: 'Solo se lee la CURP de un PDF con texto, como el que descarga el sitio de RENAPO. Mariana Torres la escribe en su portal, o tú en su ficha.',
            action: null,
        };

        expect(
            curpReadingView(
                { documentId: 'd', state: 'photo', curp: null, recorded: null },
                'Mariana Torres',
            ),
        ).toEqual({
            ...unread,
            badge: { label: 'Es una foto', variant: 'secondary' },
        });
        expect(
            curpReadingView(
                {
                    documentId: 'd',
                    state: 'unread',
                    curp: null,
                    recorded: null,
                },
                'Mariana Torres',
            ),
        ).toEqual({
            ...unread,
            badge: { label: 'PDF sin texto', variant: 'secondary' },
        });
    });
});

import { describe, expect, it } from 'vite-plus/test';

import { filedLine } from '@/lib/recruitment/candidate-requests';

const filed = {
    receivedOn: '30 de noviembre de 2026',
    dueOn: '20 de diciembre de 2026',
};

describe('what the candidate reads of a request on its way', () => {
    it('names what they asked for, when, and until when the company answers', () => {
        expect(filedLine('access', filed)).toBe(
            'Pidió sus datos el 30 de noviembre de 2026. La empresa responde a más tardar el 20 de diciembre de 2026.',
        );
        expect(filedLine('rectification', filed)).toBe(
            'Pidió corregir sus datos el 30 de noviembre de 2026. La empresa responde a más tardar el 20 de diciembre de 2026.',
        );
        expect(filedLine('opposition', filed)).toBe(
            'Se opuso al uso de sus datos el 30 de noviembre de 2026. La empresa responde a más tardar el 20 de diciembre de 2026.',
        );
    });

    it('warns that the link stops opening once an erasure is answered', () => {
        expect(filedLine('cancellation', filed)).toBe(
            'Pidió borrar sus datos el 30 de noviembre de 2026. La empresa responde a más tardar el 20 de diciembre de 2026; al hacerlo, este enlace deja de abrir.',
        );
    });
});

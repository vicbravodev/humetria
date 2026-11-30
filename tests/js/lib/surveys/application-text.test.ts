import { describe, expect, it } from 'vite-plus/test';
import {
    answersNote,
    datesFact,
    entryFact,
    daysLeft,
    nextDay,
    openNowNote,
    openLinkNotices,
    privacyNote,
    resultsNote,
    rosterNote,
} from '@/lib/surveys/application-text';

describe('the text of the page of an application', () => {
    it('warns of an open link, and of the names an identified one takes', () => {
        expect(openLinkNotices('open_link', 'anonymous')).toEqual([
            'Con enlace abierto alguien puede contestar más de una vez.',
        ]);
        expect(openLinkNotices('open_link', 'identified')).toEqual([
            'Con enlace abierto alguien puede contestar más de una vez.',
            'Humetria no verifica el nombre que escriben.',
        ]);
        expect(openLinkNotices('roster', 'identified')).toEqual([]);
    });

    it('counts the days left', () => {
        expect(daysLeft(1)).toBe('1 día');
        expect(daysLeft(2)).toBe('2 días');
    });

    it('says what the expected answers are', () => {
        expect(answersNote('anonymous', 30)).toBe(
            'Esperadas: las 30 personas que pusiste al crear la aplicación.',
        );
        expect(answersNote('identified', 30)).toBe(
            'Cada respuesta lleva el nombre que escribió la persona.',
        );
        expect(answersNote('anonymous', null)).toBe(
            'No pusiste cuántas personas esperas: solo se cuentan las respuestas.',
        );
    });

    it('locks the results of an anonymous one until it closes', () => {
        const open = {
            status: 'open' as const,
            closesText: 'sábado 5 de diciembre',
            minGroup: 5,
        };

        expect(resultsNote('anonymous', open)).toEqual({
            text: 'Es anónima: los resultados se abren cuando la aplicación cierra, el sábado 5 de diciembre.',
            button: 'Ver resultados',
        });
        expect(resultsNote('anonymous', { ...open, status: 'closed' })).toEqual(
            {
                text: 'Ya cerró: sus resultados se leen por pregunta, con grupos de 5 o más.',
                button: 'Ver resultados',
            },
        );
        expect(resultsNote('identified', open)).toEqual({
            text: 'Es identificada: los resultados se ven en vivo, también por persona. Abrir la vista por persona queda en la bitácora.',
            button: 'Ver por persona',
        });
    });

    it('says what the privacy of each mode keeps, and warns when there is no minimum', () => {
        expect(privacyNote('anonymous', 'open_link', 5)).toEqual({
            title: 'Anónima',
            text: 'No se guarda el nombre ni la hora de cada respuesta. Un grupo con menos de 5 respuestas no se muestra.',
        });
        expect(privacyNote('anonymous', 'roster', 5).text).toBe(
            'La invitación solo registra si la persona ya contestó; la respuesta no lleva liga a ella. Un grupo con menos de 5 respuestas no se muestra.',
        );
        expect(privacyNote('anonymous', 'open_link', 1).text).toContain(
            'podría permitir identificar respuestas',
        );
        expect(privacyNote('identified', 'roster', 5)).toEqual({
            title: 'Identificada',
            text: 'Quien contesta lee antes de empezar que su nombre va con sus respuestas y que RH puede verlas.',
        });
    });

    it('promises never to say who answered only when anonymous', () => {
        expect(rosterNote('anonymous')).toBe(
            'RH ve cuántas personas contestaron, nunca quiénes. El recordatorio sale por correo solo a quien no ha contestado.',
        );
        expect(rosterNote('identified')).toBe(
            'El recordatorio sale por correo solo a quien no ha contestado.',
        );
    });
});

describe('the facts and the days of an application', () => {
    it('moves a day forward, across months and years', () => {
        expect(nextDay('2026-12-05')).toBe('2026-12-06');
        expect(nextDay('2026-11-30')).toBe('2026-12-01');
        expect(nextDay('2026-12-31')).toBe('2027-01-01');
    });

    it('says when an open application closes, and what is left of it', () => {
        const card = {
            mode: 'anonymous' as const,
            entry: 'open_link' as const,
            answered: 3,
            invited: null,
            closesText: 'sábado 5 de diciembre',
        };

        expect(openNowNote(card)).toBe(
            'Cierra el sábado 5 de diciembre. Los resultados se abren al cerrarla.',
        );
        expect(openNowNote({ ...card, mode: 'identified' })).toBe(
            'Cierra el sábado 5 de diciembre.',
        );
        expect(openNowNote({ ...card, entry: 'roster', invited: 5 })).toBe(
            'Cierra el sábado 5 de diciembre. Faltan 2 personas.',
        );
        expect(openNowNote({ ...card, entry: 'roster', invited: 4 })).toBe(
            'Cierra el sábado 5 de diciembre. Falta 1 persona.',
        );
        expect(openNowNote({ ...card, entry: 'roster', invited: 3 })).toBe(
            'Cierra el sábado 5 de diciembre. Ya contestaron todas.',
        );
    });

    it('promises no minimum when the closed one has none', () => {
        expect(
            resultsNote('anonymous', {
                status: 'closed',
                closesText: 'x',
                minGroup: 1,
            }).text,
        ).toBe('Ya cerró: sus resultados se leen por pregunta.');
    });

    it('counts the people of a roster only once it launched', () => {
        expect(entryFact('open_link', 'open', null)).toBe('Enlace abierto');
        expect(entryFact('roster', 'draft', 0)).toBe('Por plantilla');
        expect(entryFact('roster', 'open', 1)).toBe(
            'Por plantilla · 1 persona',
        );
        expect(entryFact('roster', 'closed', 86)).toBe(
            'Por plantilla · 86 personas',
        );
    });

    it('reads one day as one day', () => {
        expect(datesFact('3 al 5 de diciembre')).toBe(
            'Del 3 al 5 de diciembre',
        );
        expect(datesFact('3 de diciembre')).toBe('El 3 de diciembre');
    });
});

import { describe, expect, it } from 'vite-plus/test';

import { inviteAction } from '@/lib/worker-access/access';

describe('inviting a person', () => {
    const person = {
        name: 'Eva Ríos',
        hasEmail: false,
        reachableByWhatsApp: true,
        link: null,
    };
    const sent = {
        state: 'sent' as const,
        sentAt: '2026-12-08 15:16',
        hoursLeft: 48,
    };

    it('offers to invite who has no invitation waiting, one whose link expired included', () => {
        const invite = {
            label: 'Invitar',
            title: '¿Invitar a Eva Ríos?',
            description:
                'No tiene correo: le llega por WhatsApp: lo abre en su teléfono y crea su llave de acceso. Funciona una vez y vence en 48 h; si había otro pendiente, deja de funcionar.',
            confirm: 'Enviar invitación',
        };

        expect(inviteAction(person, 48)).toEqual(invite);
        expect(
            inviteAction(
                {
                    ...person,
                    link: { ...sent, state: 'expired', hoursLeft: null },
                },
                48,
            ),
        ).toEqual(invite);
    });

    it('says an invitation already went, and when, before sending another', () => {
        expect(inviteAction({ ...person, link: sent }, 48)).toEqual({
            label: 'Reenviar',
            title: '¿Reenviar la invitación a Eva Ríos?',
            description:
                'Ya le enviamos una invitación el 8 dic · 15:16. Si la reenvías, esa deja de funcionar; la nueva funciona una vez y vence en 48 h.',
            confirm: 'Reenviar invitación',
        });
    });

    it('offers RH another link for who nothing reaches', () => {
        const unreached = { ...person, reachableByWhatsApp: false };

        expect(inviteAction(unreached, 48).label).toBe('Crear enlace');
        expect(inviteAction({ ...unreached, link: sent }, 48)).toEqual({
            label: 'Crear otro enlace',
            title: '¿Crear otro enlace para Eva Ríos?',
            description:
                'Ya hay un enlace del 8 dic · 15:16. Si creas otro, ese deja de funcionar; verás el nuevo una sola vez para entregárselo y vence en 48 h.',
            confirm: 'Crear otro enlace',
        });
    });
});

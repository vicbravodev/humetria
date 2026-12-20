import { describe, expect, it, vi } from 'vite-plus/test';

import { paletteCommands } from '@/lib/palette-commands';
import { can } from '../support/tenant-can';

const actions = () => ({
    visit: vi.fn(),
    setTheme: vi.fn(),
    toggleSidebar: vi.fn(),
});

describe("paletteCommands for the company's settings", () => {
    it('finds each setting by its name, under Configuración, and the personal account as Mi cuenta', () => {
        const commands = paletteCommands({
            isStaff: false,
            tenant: { slug: 'acme', role: 'owner', can: can(true, true) },
            sidebarExpanded: true,
            impersonating: false,
            actions: actions(),
        });

        expect(
            commands
                .filter(({ group }) => group === 'Configuración')
                .map(({ label }) => label),
        ).toEqual([
            'Usuarios',
            'Roles y permisos',
            'Marca',
            'Inicio de sesión único',
            'Canales de comunicación',
            'Privacidad de resultados',
            'Datos legales',
            'Plan y uso',
            'Por herramienta',
        ]);
        expect(commands.find(({ id }) => id === 'settings')?.label).toBe(
            'Mi cuenta',
        );
    });
});

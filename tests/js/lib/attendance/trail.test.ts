import { describe, expect, it } from 'vite-plus/test';

import { attendanceTrail } from '@/lib/attendance/trail';

describe('attendanceTrail', () => {
    it('opens with its group, Tiempo, and Asistencia, then the page', () => {
        expect(attendanceTrail('Resumen')).toEqual([
            { title: 'Tiempo' },
            { title: 'Asistencia' },
            { title: 'Resumen' },
        ]);
    });

    it('keeps the links of the levels between, and the last one is plain', () => {
        expect(
            attendanceTrail(
                { title: 'Resumen', href: '/admin/acme/attendance' },
                'Ana López',
            ),
        ).toEqual([
            { title: 'Tiempo' },
            { title: 'Asistencia' },
            { title: 'Resumen', href: '/admin/acme/attendance' },
            { title: 'Ana López' },
        ]);
    });
});

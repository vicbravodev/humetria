import { describe, expect, it } from 'vite-plus/test';
import { markPoint, pointText } from '@/lib/attendance/mark-location';

describe('markPoint', () => {
    it('reads the point of a mark and its zone from the server', () => {
        expect(
            markPoint({
                latitude: 19.43,
                longitude: -99.13,
                accuracy: 8,
                zone: {
                    name: 'Zona A',
                    latitude: 19.4,
                    longitude: -99.1,
                    radius: 60,
                },
            }),
        ).toEqual({
            latitude: 19.43,
            longitude: -99.13,
            accuracy: 8,
            zone: {
                name: 'Zona A',
                latitude: 19.4,
                longitude: -99.1,
                radius: 60,
            },
        });
        expect(
            markPoint({
                latitude: 19.43,
                longitude: -99.13,
                accuracy: null,
                zone: null,
            }),
        ).toEqual({
            latitude: 19.43,
            longitude: -99.13,
            accuracy: null,
            zone: null,
        });
    });

    it('takes nothing that is not a point', () => {
        expect(markPoint(null)).toBeNull();
        expect(markPoint({ latitude: '19.43', longitude: -99.13 })).toBeNull();
        expect(
            markPoint({
                latitude: 19.43,
                longitude: -99.13,
                accuracy: 'x',
                zone: { name: 1 },
            }),
        ).toEqual({
            latitude: 19.43,
            longitude: -99.13,
            accuracy: null,
            zone: null,
        });
    });
});

describe('pointText', () => {
    it('says the zone and how precise the reading was', () => {
        expect(
            pointText({
                latitude: 1,
                longitude: 2,
                accuracy: 8,
                zone: { name: 'Zona A', latitude: 1, longitude: 2, radius: 60 },
            }),
        ).toBe(
            'El círculo es Zona A (60 m de radio); el punto, donde marcó, con una precisión de 8 m.',
        );
        expect(
            pointText({
                latitude: 1,
                longitude: 2,
                accuracy: null,
                zone: null,
            }),
        ).toBe('El punto es donde marcó, fuera de toda zona.');
    });
});

import { describe, expect, it, vi } from 'vitest';
import { tabletWhere } from '@/lib/attendance/kiosk-position';

/** A tablet's geolocation that answers with a reading or fails with the error `code`. */
function tablet(
    answer:
        | { code: number }
        | { latitude: number; longitude: number; accuracy: number },
): Geolocation {
    return {
        getCurrentPosition: vi.fn<Geolocation['getCurrentPosition']>(
            (success, failure) => {
                if ('code' in answer) {
                    failure?.({
                        code: answer.code,
                        message: '',
                        PERMISSION_DENIED: 1,
                        POSITION_UNAVAILABLE: 2,
                        TIMEOUT: 3,
                    });
                } else {
                    success({
                        coords: {
                            ...answer,
                            altitude: null,
                            altitudeAccuracy: null,
                            heading: null,
                            speed: null,
                            toJSON: () => ({}),
                        },
                        timestamp: 0,
                        toJSON: () => ({}),
                    });
                }
            },
        ),
        watchPosition: vi.fn(),
        clearWatch: vi.fn(),
    };
}

describe('tabletWhere', () => {
    it('sends where the tablet read itself with the mark', async () => {
        await expect(
            tabletWhere(
                tablet({
                    latitude: 19.4327,
                    longitude: -99.1332,
                    accuracy: 20,
                }),
            ),
        ).resolves.toEqual({
            lat: 19.4327,
            lng: -99.1332,
            accuracy: 20,
        });
    });

    it('sends nothing to invent when the tablet cannot tell: the server refuses the mark and says why', async () => {
        await expect(tabletWhere(tablet({ code: 1 }))).resolves.toEqual({});
        await expect(tabletWhere(tablet({ code: 3 }))).resolves.toEqual({});
        await expect(tabletWhere(undefined)).resolves.toEqual({});
    });
});

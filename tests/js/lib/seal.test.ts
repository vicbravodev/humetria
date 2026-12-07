import { describe, expect, it } from 'vitest';
import { sealUrl } from '@/lib/seal';

describe('sealUrl', () => {
    it('takes the seal to the landing, measured by the surface it was on and nothing else', () => {
        expect(sealUrl('portal')).toBe(
            '/?utm_source=sello&utm_medium=producto&utm_campaign=hecho-con&utm_content=portal',
        );
        expect(sealUrl('encuesta-fin')).toBe(
            '/?utm_source=sello&utm_medium=producto&utm_campaign=hecho-con&utm_content=encuesta-fin',
        );
        expect(sealUrl('login')).toBe(
            '/?utm_source=sello&utm_medium=producto&utm_campaign=hecho-con&utm_content=login',
        );
        expect(sealUrl('verificacion')).toBe(
            '/?utm_source=sello&utm_medium=producto&utm_campaign=hecho-con&utm_content=verificacion',
        );
    });
});

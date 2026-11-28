import { describe, expect, it } from 'vite-plus/test';

import { aiVacancyId, BLANK_VACANCY } from '@/lib/recruitment/vacancy-form';

describe('aiVacancyId', () => {
    const saved = { ...BLANK_VACANCY, id: 'v-1', aiEnabled: true };

    it('is the saved vacancy when the company and the vacancy use the AI', () => {
        expect(aiVacancyId(saved, true)).toBe('v-1');
    });

    it('is null for a new vacancy, without AI in the company or in the vacancy', () => {
        expect(aiVacancyId(null, true)).toBeNull();
        expect(aiVacancyId(saved, false)).toBeNull();
        expect(aiVacancyId({ ...saved, aiEnabled: false }, true)).toBeNull();
    });
});

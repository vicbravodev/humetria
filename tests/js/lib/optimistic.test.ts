import { describe, expect, it, vi } from 'vite-plus/test';

import { REVERTED, revertWithNotice } from '@/lib/optimistic';

describe('revertWithNotice', () => {
    it('says the change went back when the server answers with something that is not a page', () => {
        const notify = vi.fn();
        const { onHttpException } = revertWithNotice(notify);

        expect(onHttpException()).toBe(false);
        expect(notify).toHaveBeenCalledWith(REVERTED);
    });

    it('says so too when the request never arrives', () => {
        const notify = vi.fn();

        expect(revertWithNotice(notify).onNetworkError()).toBe(false);
        expect(notify).toHaveBeenCalledOnce();
    });
});

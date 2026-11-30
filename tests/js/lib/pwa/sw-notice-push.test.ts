import { describe, expect, it } from 'vitest';
import { NOTICE, noticeOfPush } from '@/lib/pwa/sw-rules';

describe('noticeOfPush', () => {
    it('reads the kind from the data of the push event', () => {
        expect(
            noticeOfPush({ json: () => ({ kind: 'correction_resolved' }) })
                .body,
        ).toBe('Respondieron su solicitud de corrección');
    });

    it('shows the fixed notice when the push has no data or it is not JSON', () => {
        expect(noticeOfPush(undefined)).toEqual(NOTICE);
        expect(noticeOfPush(null)).toEqual(NOTICE);
        expect(
            noticeOfPush({
                json: () => {
                    throw new SyntaxError('Unexpected token');
                },
            }),
        ).toEqual(NOTICE);
    });
});

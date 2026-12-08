import { describe, expect, it } from 'vitest';
import { initialPageName, isStandalone } from '@/lib/page-frame';

describe('isStandalone', () => {
    it.each([
        'landing',
        'privacy-notice',
        'roadmap',
        'tool',
        'guide',
        'campaigns/survey',
        'engagement/survey',
        'surveys/respond',
        'surveys/kiosk',
        'engagement/portal-feedback',
        'seating/portal',
        'seating/portal-answers',
        'seating/portal-report',
        'seating/portal-acknowledgment',
        'organization/portal-team',
        'worker-access/notices',
        'worker-access/pending',
        'worker-access/account',
        'signatures/portal-sign',
        'signatures/verify',
        'signatures/tablet',
        'leave/portal',
        'leave/portal-team',
        'leave/portal-statement',
        'telework/portal',
        'telework/portal-checklist',
        'results/shared-report',
        'attendance/kiosk',
        'attendance/kiosk-code',
        'attendance/punch',
        'attendance/week',
        'compensation/shared-report',
        'error',
        'complaints-public/form',
        'complaints-public/follow-up',
        'disclosure/portal-policy',
        'results/portal-support',
        'disclosure-public/center',
        'recruitment/public/careers',
        'recruitment/public/vacancy',
        'recruitment/public/closed',
        'recruitment/portal/hiring',
        'recruitment/portal/vacancy',
        'recruitment/portal/candidate',
        'telework/applies',
        'tenancy/applies',
        'tenancy/onboarding',
        'disclosure/policy-write',
    ])('leaves %s outside the panel', (name) => {
        expect(isStandalone(name)).toBe(true);
    });

    it.each([
        'dashboard',
        'complaints/channel',
        'campaigns/show',
        'seating/index',
        'organization/org-chart',
        'complaints-publicity',
        'disclosure/index',
        'disclosure/policy',
        'compensation/report',
        'recruitment/vacancies',
    ])('keeps %s inside the panel', (name) => {
        expect(isStandalone(name)).toBe(false);
    });
});

describe('initialPageName', () => {
    it('reads the component of the embedded page', () => {
        expect(
            initialPageName('{"component":"campaigns/survey","props":{}}'),
        ).toBe('campaigns/survey');
    });

    it.each([undefined, null, '', '[]', 'null', '{"component":3}', '{}'])(
        'gives an empty name for %j',
        (raw) => {
            expect(initialPageName(raw)).toBe('');
        },
    );
});

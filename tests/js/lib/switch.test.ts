import { describe, expect, it } from 'vite-plus/test';

import { switchKnob, switchTrack } from '@/lib/switch';

describe('a switch', () => {
    it('is the primary color with its knob at the right when on', () => {
        expect(switchTrack(true)).toContain('bg-primary');
        expect(switchKnob(true)).toContain('translate-x-5');
    });

    it('is grey with its knob at the left when off', () => {
        expect(switchTrack(false)).toContain('bg-input');
        expect(switchTrack(false)).not.toContain('bg-primary');
        expect(switchKnob(false)).toContain('translate-x-0');
    });
});

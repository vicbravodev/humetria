import { describe, expect, it } from 'vite-plus/test';
import {
    countedLunch,
    lunchHint,
    lunchLabel,
    lunchRuleAllowed,
} from '@/lib/attendance/schedule-lunch';

describe('countedLunch', () => {
    it('counts the half hour of a continuous day, all of one that cannot leave and none of a discontinuous one', () => {
        expect(countedLunch('continuous', 60)).toBe(30);
        expect(countedLunch('continuous', 20)).toBe(20);
        expect(countedLunch('on_site', 60)).toBe(60);
        expect(countedLunch('discontinuous', 120)).toBe(0);
    });
});

describe('lunchRuleAllowed', () => {
    it('takes a discontinuous day only past an hour of lunch', () => {
        expect(lunchRuleAllowed('discontinuous', 60)).toBe(false);
        expect(lunchRuleAllowed('discontinuous', 61)).toBe(true);
        expect(lunchRuleAllowed('continuous', 60)).toBe(true);
        expect(lunchRuleAllowed('on_site', 0)).toBe(true);
    });
});

describe('lunchHint', () => {
    it('says that without minutes there is no lunch set', () => {
        expect(lunchHint('', 'continuous')).toBe(
            'Opcional. Con ella, la app dice a qué hora sale cada persona.',
        );
    });

    it('says how many minutes count and how much later the person leaves', () => {
        expect(lunchHint('60', 'continuous')).toBe(
            'Cuentan 30 min como trabajados; sale 30 min después de cumplir sus horas.',
        );
        expect(lunchHint('60', 'on_site')).toBe(
            'Toda la comida cuenta como trabajada; sale al cumplir sus horas.',
        );
        expect(lunchHint('90', 'discontinuous')).toBe(
            'La comida no cuenta como trabajada; sale 90 min después de cumplir sus horas.',
        );
        expect(lunchHint('0', 'continuous')).toBe(
            'Sin comida: sale al cumplir sus horas.',
        );
    });
});

describe('lunchLabel', () => {
    it('names the lunch of a schedule in a list, and nothing when RH set none', () => {
        expect(lunchLabel(null, null)).toBeNull();
        expect(lunchLabel(0, 'continuous')).toBe('Sin comida');
        expect(lunchLabel(60, 'continuous')).toBe('Comida 60 min, continua');
        expect(lunchLabel(45, 'on_site')).toBe('Comida 45 min, sin salir');
        expect(lunchLabel(120, 'discontinuous')).toBe(
            'Comida 120 min, discontinua',
        );
    });
});

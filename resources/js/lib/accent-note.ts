import type { AccentReading } from '@/types';

const moved = (
    mode: 'claro' | 'oscuro',
    verb: string,
    reading: AccentReading,
): string =>
    `En modo ${mode} lo ${verb} a ${reading.shown.toUpperCase()}: tu color se lee a ${reading.picked} a 1 y este llega a ${reading.reached} a 1.`;

/**
 * What «Marca» tells the owner of its accent, honestly: per mode, whether the palette moved it to read at 4.5:1, to which
 * color and from which contrast to which (BrandPalette::readings); or that it is used as picked.
 */
export function accentNote(
    picked: string,
    light: AccentReading,
    dark: AccentReading,
): string {
    const lightMoved = light.shown !== picked;
    const darkMoved = dark.shown !== picked;

    if (!lightMoved && !darkMoved) {
        return 'Se lee bien en claro y en oscuro: lo usamos tal como lo elegiste.';
    }

    // What moved first: it is what the owner needs to read.
    const changes = [
        lightMoved ? moved('claro', 'ajustamos', light) : null,
        darkMoved ? moved('oscuro', 'aclaramos', dark) : null,
    ];
    const kept = [
        lightMoved ? null : 'En modo claro se queda como lo elegiste.',
        darkMoved ? null : 'En modo oscuro se queda como lo elegiste.',
    ];

    return [...changes, ...kept].filter((part) => part !== null).join(' ');
}

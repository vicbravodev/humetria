import OptionCard from '@/components/humetria/option-card';
import ThemePreview from '@/components/settings/theme-preview';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';

const THEMES: { value: Appearance; label: string }[] = [
    { value: 'light', label: 'Claro' },
    { value: 'dark', label: 'Oscuro' },
    { value: 'system', label: 'Igual que tu equipo' },
];

/** The theme as three cards with a miniature of each; choosing one applies it right away. */
export default function ThemeChoice() {
    const { appearance, updateAppearance } = useAppearance();

    return (
        <section aria-labelledby="theme-title" className="flex flex-col gap-4">
            <div className="flex flex-col">
                <h2 id="theme-title" className="text-xl font-semibold">
                    Tema
                </h2>
                <p className="text-sm text-muted-foreground">
                    También lo cambias desde la barra superior, sin entrar aquí.
                </p>
            </div>
            <div
                role="radiogroup"
                aria-labelledby="theme-title"
                className="flex flex-wrap items-stretch gap-3"
            >
                {THEMES.map(({ value, label }) => (
                    <OptionCard
                        key={value}
                        name="appearance"
                        value={value}
                        checked={appearance === value}
                        onChange={() => updateAppearance(value)}
                        hideInput
                        compact
                        className="flex-[1_1_180px] flex-col items-stretch gap-2.5 text-sm"
                    >
                        <ThemePreview theme={value} />
                        {label}
                    </OptionCard>
                ))}
            </div>
        </section>
    );
}

import OptionCardGroup from '@/components/humetria/option-card-group';
import { sampleSize } from '@/lib/campaigns';

/**
 * Who answers Guía III: the representative sample of III.1 (the default) or everyone, as the design system's option
 * cards (pantalla NOM035-Nueva).
 */
export default function PopulationField({
    workers,
    error,
}: {
    workers: number;
    error: string | undefined;
}) {
    const options = [
        {
            value: 'sample',
            label: `Muestra representativa · ${sampleSize(workers) ?? 0} personas`,
            hint: `Humetría la sortea en proporción por género, como pide la norma (III.1). La Guía I llega a las ${workers}.`,
        },
        {
            value: 'all',
            label: `Todas las personas · ${workers}`,
            hint: 'Más respuestas y más tiempo de tu gente.',
        },
    ];

    return (
        <OptionCardGroup
            name="population"
            legend="A quién se aplica la Guía III"
            options={options}
            defaultValue="sample"
            error={error}
        />
    );
}

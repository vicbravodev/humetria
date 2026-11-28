import { Banknote, Building2, Clock, FileText, MapPin } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { CareersVacancy } from '@/types';

/** «Datos clave»: salary, place, schedule, mode and contract, each in its cell; one the vacancy does not say is left out. */
export default function CareersKeyFacts({
    facts,
}: {
    facts: CareersVacancy['facts'];
}) {
    const cells: {
        icon: LucideIcon;
        label: string;
        value: string | null;
        note?: string | null;
        big?: boolean;
    }[] = [
        {
            icon: Banknote,
            label: 'Salario',
            value: facts.salary,
            note: facts.salaryUnit,
            big: true,
        },
        { icon: MapPin, label: 'Lugar', value: facts.place },
        { icon: Clock, label: 'Horario', value: facts.schedule },
        { icon: Building2, label: 'Modalidad', value: facts.mode },
        { icon: FileText, label: 'Contrato', value: facts.contract },
    ];

    return (
        <ul
            aria-label="Datos clave de la vacante"
            className="grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] overflow-hidden rounded-[14px] border bg-card"
        >
            {cells.map(({ icon: Icon, label, value, note, big }) =>
                value === null ? null : (
                    <li
                        key={label}
                        className="-mr-px -mb-px flex items-start gap-3 border-r border-b px-5 py-[18px]"
                    >
                        <Icon
                            aria-hidden
                            className="mt-[3px] size-[22px] shrink-0 text-primary"
                        />
                        <span>
                            <span className="block text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                {label}
                            </span>
                            <span
                                className={
                                    big === true
                                        ? 'block text-xl font-semibold tabular-nums'
                                        : 'block text-base font-medium'
                                }
                            >
                                {value}
                            </span>
                            {note !== undefined && note !== null && (
                                <span className="block text-sm text-muted-foreground">
                                    {note}
                                </span>
                            )}
                        </span>
                    </li>
                ),
            )}
        </ul>
    );
}

import {
    Clock,
    GraduationCap,
    HeartHandshake,
    Lightbulb,
    Scale,
    ShieldCheck,
    TrendingUp,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';
import type { CareersPublicValue, CareersValueIcon } from '@/types';

/** The closed list of icons of a value (CareersValueIcon), as lucide draws them. */
const ICONS: Record<CareersValueIcon, LucideIcon> = {
    shield: ShieldCheck,
    growth: TrendingUp,
    time: Clock,
    care: HeartHandshake,
    team: Users,
    learning: GraduationCap,
    fairness: Scale,
    ideas: Lightbulb,
};

/** «Por qué trabajar en…»: each value the company wrote, on its card. */
export default function CareersValues({
    values,
}: {
    values: CareersPublicValue[];
}) {
    return (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(260px,1fr))] gap-4">
            {values.map((value) => (
                <article
                    key={value.title}
                    className="flex flex-col gap-3 rounded-[14px] border bg-card p-6"
                >
                    <IconTile icon={ICONS[value.icon]} />
                    <h3 className="text-xl font-semibold">{value.title}</h3>
                    <p className="text-base leading-[1.625rem] text-muted-foreground">
                        {value.text}
                    </p>
                </article>
            ))}
        </div>
    );
}

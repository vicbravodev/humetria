import { Plus } from 'lucide-react';
import CareersCheckList from '@/components/recruitment/careers-check-list';

/** «Lo que pedimos»: the indispensable and the desirable, each in its box; one with nothing is left out. */
export default function CareersRequirements({
    required,
    desirable,
}: {
    required: string[];
    desirable: string[];
}) {
    return (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(260px,1fr))] gap-4">
            {required.length > 0 && (
                <div className="flex flex-col gap-3 rounded-[14px] border bg-card p-5">
                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        Indispensable
                    </p>
                    <CareersCheckList items={required} />
                </div>
            )}
            {desirable.length > 0 && (
                <div className="flex flex-col gap-3 rounded-[14px] border bg-card p-5">
                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        Deseable
                    </p>
                    <CareersCheckList
                        items={desirable}
                        icon={Plus}
                        iconClassName="text-muted-foreground"
                    />
                    <p className="text-[0.9375rem] text-muted-foreground">
                        Si no lo tiene, postúlese igual: le enseñamos.
                    </p>
                </div>
            )}
        </div>
    );
}

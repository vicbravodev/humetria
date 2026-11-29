import { ListChecks } from 'lucide-react';
import SettingRow from '@/components/humetria/setting-row';
import OptionCard from '@/components/humetria/option-card';
import type { SeatEditing, SeatFeatureOption } from '@/types';

/** The nine characteristics of Quinta F: each one the seat has, with what the DOF says it gives. */
export default function SeatFeaturesFields({
    seat,
    features,
}: {
    seat: SeatEditing | null;
    features: SeatFeatureOption[];
}) {
    return (
        <SettingRow
            icon={ListChecks}
            title="Características"
            description="Marca las que tiene este asiento."
        >
            <div className="grid gap-2 sm:grid-cols-2">
                {features.map((feature) => (
                    <div key={feature.value} className="grid">
                        <input type="hidden" name={feature.value} value="0" />
                        <OptionCard
                            type="checkbox"
                            name={feature.value}
                            value="1"
                            defaultChecked={
                                seat?.features[feature.value] === true
                            }
                            hint={feature.hint}
                        >
                            {feature.label}
                        </OptionCard>
                    </div>
                ))}
            </div>
        </SettingRow>
    );
}

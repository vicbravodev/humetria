import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import PillChoice from '@/components/humetria/pill-choice';
import { VALUE_ICONS } from '@/lib/recruitment/careers';
import type { CareersValueIcon } from '@/types';

/** The icon of a value, from the closed list the public page knows how to draw. */
export default function SettingsCareersIconField({
    name,
    value,
    error,
}: {
    name: string;
    value: string;
    error: string | undefined;
}) {
    const [icon, setIcon] = useState<CareersValueIcon | null>(
        VALUE_ICONS.find((option) => option.value === value)?.value ?? null,
    );

    return (
        <div className="grid gap-2">
            <PillChoice
                name={name}
                legend="Ícono"
                options={VALUE_ICONS}
                value={icon}
                onChange={setIcon}
            />
            <InputError message={error} />
        </div>
    );
}

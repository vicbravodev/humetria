import type { ReactNode } from 'react';
import { Checkbox } from '@/components/ui/checkbox';

/**
 * One channel in «Canales activos»: its mark, its name and what it costs, and the box that turns it on. The whole row is
 * the label, so a finger anywhere on it turns the channel on or off.
 */
export default function ChannelToggleRow({
    id,
    mark,
    name,
    about,
    checked,
    disabled = false,
    onChange,
}: {
    id: string;
    mark: ReactNode;
    name: string;
    about: string;
    checked: boolean;
    disabled?: boolean;
    onChange: (checked: boolean) => void;
}) {
    return (
        <label
            htmlFor={id}
            className="flex min-h-18 cursor-pointer items-center gap-4 px-5 py-3 has-disabled:cursor-not-allowed"
        >
            <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                {mark}
            </span>
            <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span className="font-medium">{name}</span>
                <span className="text-sm text-muted-foreground">{about}</span>
            </span>
            <span className="flex min-h-11 items-center gap-3">
                <Checkbox
                    id={id}
                    checked={checked}
                    disabled={disabled}
                    onCheckedChange={(next) => onChange(next === true)}
                />
            </span>
        </label>
    );
}

import type { ReactNode } from 'react';

/** One answer among a few, a card with what it means under it (canvas «Cómo llega» and «A quién se invita»). */
export default function OptionCard({
    name,
    value,
    checked,
    hint,
    onSelect,
    children,
}: {
    name: string;
    value: string;
    checked: boolean;
    hint: string;
    onSelect: () => void;
    children: ReactNode;
}) {
    return (
        <label className="flex min-h-[52px] cursor-pointer items-start gap-3 rounded-lg border border-input bg-card px-4 py-3 transition-colors duration-100 ease-out hover:bg-muted has-checked:border-2 has-checked:border-primary has-checked:bg-accent has-checked:px-[15px] has-checked:py-[11px] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring">
            <input
                type="radio"
                name={name}
                value={value}
                checked={checked}
                onChange={onSelect}
                className="mt-0.5 size-5 shrink-0 accent-primary"
            />
            <span className="grid gap-0.5">
                <span className="font-medium">{children}</span>
                <span className="text-sm text-muted-foreground">{hint}</span>
            </span>
        </label>
    );
}

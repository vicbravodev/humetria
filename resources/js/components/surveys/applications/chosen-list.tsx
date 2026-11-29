import { X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { Option } from '@/lib/option-search';

/** The centers or areas a roster invites, each with the way to take it away. */
export default function ChosenList({
    label,
    chosen,
    onRemove,
}: {
    label: string;
    chosen: Option[];
    onRemove: (value: string) => void;
}) {
    if (chosen.length === 0) {
        return null;
    }

    return (
        <ul aria-label={label} className="flex flex-wrap gap-2">
            {chosen.map((option) => (
                <li
                    key={option.value}
                    className="inline-flex items-center gap-1 rounded-full bg-accent py-1 pr-1 pl-3 text-sm text-primary"
                >
                    {option.label}
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="touch-hit size-6"
                        aria-label={`Quitar ${option.label}`}
                        onClick={() => onRemove(option.value)}
                    >
                        <X aria-hidden />
                    </Button>
                </li>
            ))}
        </ul>
    );
}

import { X } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useItemKeys } from '@/hooks/use-item-keys';
import { cn } from '@/lib/utils';

/**
 * The options of a question, or the statements of a matrix: one field each, a button to take one away and one to add
 * another. A choice shows the mark the person will tap (round for one, square for several).
 */
export default function ListEditor({
    legend,
    items,
    noun,
    mark,
    readOnly,
    onRename,
    onChange,
    addLabel,
    footer,
}: {
    legend: string;
    items: string[];
    /** «la opción», «la afirmación»: for what each field is called aloud. */
    noun: { one: string; the: string };
    mark: 'round' | 'square' | null;
    readOnly: boolean;
    onRename: (index: number, text: string) => void;
    onChange: (items: string[]) => void;
    addLabel: string;
    footer?: ReactNode;
}) {
    const keys = useItemKeys(items.length);

    return (
        <fieldset className="flex flex-col gap-2">
            <legend className="mb-2 text-sm font-medium">{legend}</legend>
            {items.map((item, index) => (
                <div key={keys.keys[index]} className="flex items-center gap-2">
                    {mark !== null && (
                        <span
                            aria-hidden
                            className={cn(
                                'size-[18px] shrink-0 border border-input',
                                mark === 'round'
                                    ? 'rounded-full'
                                    : 'rounded-sm',
                            )}
                        />
                    )}
                    <Input
                        value={item}
                        disabled={readOnly}
                        maxLength={120}
                        aria-label={`${noun.one} ${index + 1}`}
                        onChange={(event) =>
                            onRename(index, event.target.value)
                        }
                        className="min-w-0 flex-1"
                    />
                    {!readOnly && (
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label={`Quitar ${noun.the} ${index + 1}`}
                            onClick={() => {
                                keys.removeAt(index);
                                onChange(items.filter((_, at) => at !== index));
                            }}
                        >
                            <X aria-hidden />
                        </Button>
                    )}
                </div>
            ))}
            {!readOnly && (
                <div className="flex flex-wrap items-center gap-3">
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => {
                            keys.add();
                            onChange([
                                ...items,
                                `${noun.one} ${items.length + 1}`,
                            ]);
                        }}
                    >
                        {addLabel}
                    </Button>
                    {footer}
                </div>
            )}
        </fieldset>
    );
}

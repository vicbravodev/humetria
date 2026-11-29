import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

/**
 * A short list of texts of the ad (the day to day, the benefits): one field each, up to `max`. An empty one is dropped
 * when saving.
 */
export default function VacancyTextList({
    name,
    legend,
    list,
}: {
    name: string;
    legend: string;
    list: {
        initial: string[];
        max: number;
        add: string;
        maxLength: number;
        error?: string | undefined;
    };
}) {
    const [items, setItems] = useState(() =>
        list.initial.map((text, key) => ({ key, text })),
    );
    const nextKey = () => Math.max(-1, ...items.map((item) => item.key)) + 1;

    return (
        <fieldset className="flex flex-col gap-2">
            <legend className="mb-2 text-sm font-medium">{legend}</legend>
            {items.length > 0 && (
                <ul className="flex flex-col gap-2">
                    {items.map((item, index) => (
                        <li key={item.key} className="flex items-center gap-2">
                            <Input
                                name={`${name}[${index}]`}
                                aria-label={`${legend}, ${index + 1}`}
                                maxLength={list.maxLength}
                                defaultValue={item.text}
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-11 shrink-0"
                                aria-label={`Quitar ${index + 1}`}
                                onClick={() =>
                                    setItems((current) =>
                                        current.filter(
                                            (other) => other.key !== item.key,
                                        ),
                                    )
                                }
                            >
                                <X aria-hidden />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            {items.length < list.max && (
                <Button
                    type="button"
                    variant="outline"
                    className="self-start"
                    onClick={() =>
                        setItems((current) => [
                            ...current,
                            { key: nextKey(), text: '' },
                        ])
                    }
                >
                    <Plus aria-hidden />
                    {list.add}
                </Button>
            )}
            <InputError message={list.error} />
        </fieldset>
    );
}

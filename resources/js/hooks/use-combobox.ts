import type { KeyboardEvent } from 'react';
import { useEffect, useState } from 'react';
import type { OptionSource } from '@/hooks/use-option-search';
import { useOptionSearch } from '@/hooks/use-option-search';
import { moveActive } from '@/lib/commands';
import type { Option } from '@/lib/option-search';

type ChoiceHandlers = {
    defaultValue?: Option | undefined;
    onChange?: ((option: Option) => void) | undefined;
};

/**
 * The state of a Combobox's search: what was typed, the options it finds, the one the arrows point at
 * (kept in view; `loading` is for the note to be only read out while it searches, since showing it would resize the popover twice), the chosen option and whether it is open, and the keys that move it or pick it.
 */
export function useCombobox(
    id: string,
    source: OptionSource,
    { defaultValue, onChange }: ChoiceHandlers,
) {
    const [selected, setSelected] = useState(defaultValue);
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const { options, note, loading } = useOptionSearch(source, query, open);
    const listId = `${id}-options`;
    const activeId =
        options[active] === undefined ? undefined : `${listId}-${active}`;

    useEffect(() => {
        if (activeId !== undefined) {
            document
                .getElementById(activeId)
                ?.scrollIntoView({ block: 'nearest' });
        }
    }, [activeId]);

    // Picking starts the next search from scratch; an added option is from then on just its label. Whoever listens gets
    // any other field the option brings (the tabulator's figure of a grade).
    const pick = (option: Option) => {
        const { isNew: _added, ...chosen } = option;
        setQuery('');
        setActive(0);
        setSelected({ value: option.value, label: option.label });
        setOpen(false);
        onChange?.(chosen);
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        const option = options[active];
        const next = moveActive(event.key, active, options.length);

        if (event.key === 'Enter' || next !== undefined) {
            event.preventDefault();
        }

        if (event.key === 'Enter' && option !== undefined) {
            pick(option);
        } else if (next !== undefined) {
            setActive(next);
        }
    };

    const type = (text: string) => {
        setQuery(text);
        setActive(0);
    };

    return {
        selected,
        open,
        setOpen,
        query,
        type,
        options,
        note,
        loading,
        active,
        setActive,
        listId,
        activeId,
        onKeyDown,
        pick,
    };
}

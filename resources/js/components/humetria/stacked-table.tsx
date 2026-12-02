import type { ComponentProps } from 'react';
import { Table } from '@/components/ui/table';
import { cn } from '@/lib/utils';

const ON_PHONE =
    'not-print:max-md:block not-print:max-md:[&_tbody]:block not-print:max-md:[&_td]:block not-print:max-md:[&_td]:h-auto not-print:max-md:[&_td]:min-w-0 not-print:max-md:[&_td]:p-0 not-print:max-md:[&_thead]:hidden not-print:max-md:[&_tr]:flex not-print:max-md:[&_tr]:flex-wrap not-print:max-md:[&_tr]:items-center not-print:max-md:[&_tr]:gap-x-4 not-print:max-md:[&_tr]:gap-y-2 not-print:max-md:[&_tr]:px-4 not-print:max-md:[&_tr]:py-3';

/** The same cards, decided by the room the table has (under 56rem), not by the window: a sidebar takes a good part of it. */
const IN_NARROW_FRAME =
    'not-print:@max-4xl:block not-print:@max-4xl:[&_tbody]:block not-print:@max-4xl:[&_td]:block not-print:@max-4xl:[&_td]:h-auto not-print:@max-4xl:[&_td]:min-w-0 not-print:@max-4xl:[&_td]:p-0 not-print:@max-4xl:[&_thead]:hidden not-print:@max-4xl:[&_tr]:flex not-print:@max-4xl:[&_tr]:flex-wrap not-print:@max-4xl:[&_tr]:items-center not-print:@max-4xl:[&_tr]:gap-x-4 not-print:@max-4xl:[&_tr]:gap-y-2 not-print:@max-4xl:[&_tr]:px-4 not-print:@max-4xl:[&_tr]:py-3';

/**
 * A table that, on a phone, turns each row into a card: the cells wrap one after another instead of running off to the
 * right where the ribbon, the notices and the action cannot be seen. On paper it is always the table, whatever the width of
 * the sheet. The header goes (the cells say what they are); give the cell that names the row `max-md:w-full` so it takes
 * the first line. From `md` up it is the usual table. A table of many columns is `wide`: it turns into cards whenever its
 * own frame is under 56rem, and its cells use `@max-4xl:` where the others use `max-md:`.
 */
export default function StackedTable({
    className,
    wide = false,
    ...props
}: ComponentProps<typeof Table> & { wide?: boolean }) {
    const table = (
        <Table
            className={cn(wide ? IN_NARROW_FRAME : ON_PHONE, className)}
            {...props}
        />
    );

    return wide ? <div className="@container">{table}</div> : table;
}

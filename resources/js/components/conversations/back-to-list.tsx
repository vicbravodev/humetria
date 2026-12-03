import { Link, usePage } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { inboxQuery } from '@/lib/conversations';
import { index } from '@/routes/conversations';
import type { InboxFilters } from '@/types';

/** On a phone the conversation is a screen of its own: back to the list, in the tab and search it came from. */
export default function BackToList() {
    const { filters } = usePage<{ filters: InboxFilters }>().props;

    return (
        <Button
            asChild
            variant="ghost"
            size="sm"
            className="self-start xl:hidden"
        >
            <Link href={index.url({ query: inboxQuery(filters) })}>
                <ChevronLeft aria-hidden />
                Volver a conversaciones
            </Link>
        </Button>
    );
}

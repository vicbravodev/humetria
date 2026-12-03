import { router } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useId, useState } from 'react';
import NoticesForm from '@/components/conversations/notices-form';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Skeleton } from '@/components/ui/skeleton';
import type { NoticePreferences } from '@/types';

/** «Mis avisos», at the top of the inbox: the card asks for this person's notices when it opens, and closes once saved. */
export default function NoticesButton({
    notices,
}: {
    notices: NoticePreferences | undefined;
}) {
    const [open, setOpen] = useState(false);
    const title = useId();
    const toggle = (next: boolean) => {
        setOpen(next);

        if (next) {
            router.reload({ only: ['notices'], async: true });
        }
    };

    return (
        <Popover open={open} onOpenChange={toggle}>
            <PopoverTrigger asChild>
                <Button variant="outline">
                    <Bell aria-hidden />
                    Mis avisos
                </Button>
            </PopoverTrigger>
            <PopoverContent
                align="end"
                collisionPadding={16}
                aria-labelledby={title}
                className="flex w-[min(22rem,calc(100vw-2rem))] flex-col gap-4 p-5"
            >
                <div className="flex flex-col gap-0.5">
                    <h2 id={title} className="text-card-title">
                        Mis avisos
                    </h2>
                    <p className="text-caption text-muted-foreground">
                        Sale uno por conversación hasta que alguien la abra.
                    </p>
                </div>
                {notices === undefined ? (
                    <Skeleton className="h-48 w-full" />
                ) : (
                    <NoticesForm
                        notices={notices}
                        onSaved={() => setOpen(false)}
                    />
                )}
            </PopoverContent>
        </Popover>
    );
}

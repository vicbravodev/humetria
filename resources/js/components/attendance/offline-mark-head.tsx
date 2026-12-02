import { OFFLINE_GRID } from '@/lib/attendance/correction-queue';
import { cn } from '@/lib/utils';

/** The captions of the marks' table, only where the list has the width; the box column only for whoever resolves. */
export default function OfflineMarkHead({
    canResolve,
}: {
    canResolve: boolean;
}) {
    return (
        <div
            aria-hidden
            className={cn(
                'hidden min-h-11 items-center bg-muted pr-6 text-caption text-muted-foreground @xl:flex',
                canResolve ? 'pl-11' : 'pl-6',
            )}
        >
            <div className={cn(OFFLINE_GRID, 'flex-1')}>
                <span>Persona</span>
                <span>Marca</span>
                <span>Qué se sabe</span>
                <span>Banderas</span>
            </div>
        </div>
    );
}

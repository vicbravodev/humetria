import { Link } from '@inertiajs/react';
import { Ellipsis } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { BreadcrumbItem } from '@/types';

/** «…» in a long trail: the middle levels it folds, each one a way back when it has its link. */
export function AppBreadcrumbsMore({ crumbs }: { crumbs: BreadcrumbItem[] }) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                aria-label="Ver la ruta completa"
                className="flex size-6 items-center justify-center rounded-sm text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            >
                <Ellipsis aria-hidden className="size-4" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start">
                {crumbs.map((crumb, index) =>
                    crumb.href === undefined ? (
                        <DropdownMenuItem
                            key={`${crumb.title}-${index}`}
                            disabled
                        >
                            {crumb.title}
                        </DropdownMenuItem>
                    ) : (
                        <DropdownMenuItem
                            key={`${crumb.title}-${index}`}
                            asChild
                        >
                            <Link href={crumb.href}>{crumb.title}</Link>
                        </DropdownMenuItem>
                    ),
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

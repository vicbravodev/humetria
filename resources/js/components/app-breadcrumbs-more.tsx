import RowMenu from '@/components/humetria/row-menu';
import type { BreadcrumbItem } from '@/types';

/** «…» in a long trail: the middle levels it folds, each one a way back when it has its link. */
export function AppBreadcrumbsMore({ crumbs }: { crumbs: BreadcrumbItem[] }) {
    return (
        <RowMenu
            label="Ver la ruta completa"
            items={crumbs.map((crumb) => ({
                label: crumb.title,
                ...(crumb.href === undefined ? {} : { href: crumb.href }),
            }))}
        />
    );
}

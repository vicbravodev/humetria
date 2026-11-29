import { Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Fragment } from 'react';
import { AppBreadcrumbsMore } from '@/components/app-breadcrumbs-more';
import { useNavTenant } from '@/hooks/use-nav-tenant';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { navTrail } from '@/lib/app-navigation';
import { navSections } from '@/lib/nav-sections';
import type { BreadcrumbItem } from '@/types';

/** A trail longer than this keeps its first level and its last two, and folds the rest into «…». */
const WHOLE = 3;

/**
 * Where the page sits, in the top bar (pantallas: every panel page): "Autopartes Demo › Empleados",
 * "NOM-035 › Oficinas Monterrey". A page that sets none gets its place in the sidebar.
 */
export function AppBreadcrumbs({ items }: { items: BreadcrumbItem[] }) {
    const { auth, tenant } = usePage().props;
    const navTenant = useNavTenant();
    const { currentUrl } = useCurrentUrl();
    const trail =
        items.length > 0
            ? items
            : navTrail(
                  navSections({
                      tenant: navTenant,
                      isStaff: auth.isStaff,
                      isSuperadmin: auth.isSuperadmin,
                      home: tenant?.trade_name ?? 'Humetría',
                  }),
                  currentUrl,
              );

    if (trail.length === 0) {
        return null;
    }

    const folded = trail.length > WHOLE ? trail.slice(1, -2) : [];
    const shown =
        folded.length === 0
            ? trail
            : [...trail.slice(0, 1), ...trail.slice(-2)];
    const last = shown.length - 1;

    return (
        <nav aria-label="Ruta" className="min-w-0">
            <ol className="flex min-w-0 items-center gap-1.5 text-meta">
                {shown.map((crumb, index) => (
                    <Fragment key={`${crumb.title}-${index}`}>
                        {index > 0 && (
                            // On a phone only the last crumb shows, so its arrows go too.
                            <ChevronRight
                                aria-hidden
                                className="hidden size-4 shrink-0 text-muted-foreground sm:block"
                            />
                        )}
                        {index === 1 && folded.length > 0 && (
                            <>
                                <li className="hidden shrink-0 sm:block">
                                    <AppBreadcrumbsMore crumbs={folded} />
                                </li>
                                <ChevronRight
                                    aria-hidden
                                    className="hidden size-4 shrink-0 text-muted-foreground sm:block"
                                />
                            </>
                        )}
                        <li
                            className={
                                index === last
                                    ? 'max-w-full shrink-0 truncate font-medium'
                                    : 'hidden min-w-[4ch] truncate text-muted-foreground sm:block'
                            }
                            aria-current={index === last ? 'page' : undefined}
                        >
                            {crumb.href !== undefined && index < last ? (
                                <Link
                                    href={crumb.href}
                                    className="rounded-sm transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                >
                                    {crumb.title}
                                </Link>
                            ) : (
                                crumb.title
                            )}
                        </li>
                    </Fragment>
                ))}
            </ol>
        </nav>
    );
}

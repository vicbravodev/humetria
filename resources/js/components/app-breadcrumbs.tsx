import { Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Fragment } from 'react';
import { AppBreadcrumbsMore } from '@/components/app-breadcrumbs-more';
import { useNavTenant } from '@/hooks/use-nav-tenant';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { navTrail } from '@/lib/app-navigation';
import { navSections } from '@/lib/nav-sections';
import { useConversationsUnread } from '@/hooks/use-conversations-unread';
import type { BreadcrumbItem } from '@/types';

/**
 * A trail longer than this keeps its first level (when it is a page) and its last two, and folds the rest into «…». The
 * page's own crumb gives way last, with an ellipsis, so it never runs under the search.
 */
const WHOLE = 3;

/**
 * Where the page sits, in the top bar (pantallas: every panel page): "Autopartes Demo › Empleados",
 * "NOM-035 › Oficinas Monterrey". A page that sets none gets its place in the sidebar.
 */
export function AppBreadcrumbs({ items }: { items: BreadcrumbItem[] }) {
    const { auth, tenant } = usePage().props;
    const navTenant = useNavTenant();
    const conversations = useConversationsUnread();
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
                      conversations,
                  }),
                  currentUrl,
              );

    if (trail.length === 0) {
        return null;
    }

    // The first level stays when it is a page; a group of the menu without one folds with the rest.
    const head = trail[0]?.href === undefined ? 0 : 1;
    const folded = trail.length > WHOLE ? trail.slice(head, -2) : [];
    const shown =
        folded.length === 0
            ? trail
            : [...trail.slice(0, head), ...trail.slice(-2)];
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
                        {index === head && folded.length > 0 && (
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
                                    ? 'max-w-full min-w-0 truncate font-medium'
                                    : 'hidden min-w-[4ch] shrink-[1000] truncate text-muted-foreground sm:block'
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

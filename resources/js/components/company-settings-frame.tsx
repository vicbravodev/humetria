import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useNavTenant } from '@/hooks/use-nav-tenant';
import { companySettingsItems } from '@/lib/company-settings';
import { cn, toPath } from '@/lib/utils';

/**
 * «Configuración» of the company (pantallas: Configuración de la empresa): its sections at the left, as the personal
 * account does, and the open one at the right (from 1024 px: below that, with the panel's menu open, they go above it). The
 * section's page brings its own PageHeader, captioned «Configuración».
 */
export default function CompanySettingsFrame({
    children,
}: {
    children: ReactNode;
}) {
    const tenant = useNavTenant();
    const { currentUrl } = useCurrentUrl();
    const items = companySettingsItems(tenant);

    return (
        <div className="grid w-full items-start gap-8 px-4 py-6 md:px-10 md:py-8 lg:grid-cols-[240px_minmax(0,1fr)]">
            <nav
                aria-label="Configuración de la empresa"
                className="flex flex-col gap-0.5"
            >
                {items.map((item) => {
                    const url = toPath(item.href);
                    const current =
                        currentUrl === url || currentUrl.startsWith(`${url}/`);

                    return (
                        <Link
                            key={url}
                            href={item.href}
                            aria-current={current ? 'page' : undefined}
                            className={cn(
                                'flex min-h-11 items-center gap-3 rounded-lg px-2.5 text-meta transition-colors duration-fast ease-out hover:bg-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&>svg]:size-5 [&>svg]:text-muted-foreground',
                                item.title === 'Por herramienta' &&
                                    'mt-2 border-t pt-2',
                                current &&
                                    'bg-card font-medium ring-1 ring-border hover:bg-card [&>svg]:text-primary',
                            )}
                        >
                            {item.icon && <item.icon aria-hidden />}
                            {item.title}
                        </Link>
                    );
                })}
            </nav>
            <div className="flex min-w-0 flex-col gap-8">{children}</div>
        </div>
    );
}

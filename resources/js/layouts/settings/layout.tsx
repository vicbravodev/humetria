import { Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { ShieldCheck, Sun, UserRound } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import PageHeader from '@/components/humetria/page-header';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { settingsNavItems } from '@/lib/app-navigation';
import { cn, toUrl } from '@/lib/utils';

const ICONS: Record<string, LucideIcon> = {
    Perfil: UserRound,
    Seguridad: ShieldCheck,
    Apariencia: Sun,
};

/** The personal account (pantallas: Ajustes): its sections at the left, the one open in a card at the right. */
export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { impersonator } = usePage().props;

    return (
        <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
            <PageHeader
                title="Mi cuenta"
                description="Tu perfil, tu seguridad y cómo ves Humetría. Lo de la empresa está en Configuración."
            />

            <div className="flex flex-wrap items-start gap-8">
                <nav
                    className="flex w-full flex-col gap-0.5 md:max-w-[220px] md:flex-[1_1_200px]"
                    aria-label="Mi cuenta"
                >
                    {settingsNavItems(impersonator !== null).map((item) => {
                        const current = isCurrentOrParentUrl(item.href);
                        const Icon = ICONS[item.title];

                        return (
                            <Link
                                key={toUrl(item.href)}
                                href={item.href}
                                aria-current={current ? 'page' : undefined}
                                className={cn(
                                    'flex min-h-11 items-center gap-3 rounded-lg px-2.5 text-meta transition-colors duration-150 ease-out hover:bg-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&>svg]:size-5 [&>svg]:text-muted-foreground',
                                    current &&
                                        'bg-card font-medium ring-1 ring-border hover:bg-card [&>svg]:text-primary',
                                )}
                            >
                                {Icon !== undefined && <Icon aria-hidden />}
                                {item.title}
                            </Link>
                        );
                    })}
                </nav>

                <div className="flex w-full max-w-[880px] min-w-0 flex-[999_1_480px] flex-col gap-10 card p-6">
                    {children}
                </div>
            </div>
        </div>
    );
}

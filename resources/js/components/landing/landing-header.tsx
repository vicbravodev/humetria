import { Link } from '@inertiajs/react';
import Logo from '@/components/humetria/logo';
import HeaderNav from '@/components/landing/header-nav';
import { WRAP } from '@/components/landing/landing-layout';
import ToolsMenu from '@/components/landing/tools-menu';
import LandingThemeMenu from '@/components/landing/landing-theme-menu';
import { Button } from '@/components/ui/button';
import { useScrolled } from '@/hooks/use-scrolled';
import { cn } from '@/lib/utils';
import { dashboard, home } from '@/routes';

/**
 * Logo, the sections in a pill at the center and the two ways in at the right. Over the hero it has no edge; once the
 * page moves under it, it takes the background, a line and a soft shadow.
 */
export default function LandingHeader({
    sectionBase = '',
}: {
    sectionBase?: string;
}) {
    const scrolled = useScrolled();

    return (
        <header
            className={cn(
                'sticky top-0 z-10 border-b transition-[background-color,border-color,box-shadow] duration-base ease-out',
                // Once content passes under it, it turns translucent and blurs it, so the page shows through.
                scrolled
                    ? 'border-border bg-background/80 shadow-raised backdrop-blur-xl backdrop-saturate-150'
                    : 'border-transparent bg-background',
            )}
        >
            <div
                className={cn(
                    WRAP,
                    'grid h-16 grid-cols-[1fr_auto] items-center gap-3 lg:grid-cols-[1fr_auto_1fr]',
                )}
            >
                {/* On the landing the logo stays in the document; from any other page it is a link out, so PostHog and the CSP load with the landing. */}
                {sectionBase === '' ? (
                    <Link
                        href={home()}
                        className="flex min-h-11 min-w-11 items-center justify-self-start rounded-md"
                    >
                        <span className="sm:hidden">
                            <Logo kind="symbol" className="size-8" />
                        </span>
                        <span className="hidden sm:block">
                            <Logo className="h-7" />
                        </span>
                    </Link>
                ) : (
                    <a
                        href={home().url}
                        aria-label="Humetría, inicio"
                        className="flex min-h-11 min-w-11 items-center justify-self-start rounded-md"
                    >
                        <span className="sm:hidden">
                            <Logo kind="symbol" className="size-8" />
                        </span>
                        <span className="hidden sm:block">
                            <Logo className="h-7" />
                        </span>
                    </a>
                )}
                <HeaderNav sectionBase={sectionBase} />
                <div className="flex items-center gap-1 justify-self-end">
                    {/* On a phone the theme lives in the footer: the header only fits the logo and the two ways in. */}
                    <span className="hidden sm:block">
                        <LandingThemeMenu />
                    </span>
                    <Button
                        asChild
                        variant="ghost"
                        size="sm"
                        className="font-normal max-sm:h-11"
                    >
                        <a
                            data-track="sign_in_click"
                            data-track-target="header"
                            href={dashboard().url}
                            data-test="sign-in"
                        >
                            {/* Under 360 px the long label pushes the menu button off the screen. */}
                            <span className="min-[360px]:hidden">Entrar</span>
                            <span className="max-[359px]:hidden">
                                Iniciar sesión
                            </span>
                        </a>
                    </Button>
                    <Button
                        asChild
                        size="sm"
                        className="ml-1 pill-9 pill-pad-4 max-sm:pill-11"
                    >
                        <a
                            data-track="cta_click"
                            data-track-target="header_demo"
                            href={`${sectionBase}#agenda-una-demo`}
                            data-test="header-demo"
                        >
                            {/* On a phone the short label leaves room for the logo beside the sign in and the menu. */}
                            <span className="sm:hidden">Demo</span>
                            <span className="hidden sm:inline">
                                Agenda una demo
                            </span>
                        </a>
                    </Button>
                    <ToolsMenu variant="icon" className="ml-1 lg:hidden" />
                </div>
            </div>
        </header>
    );
}

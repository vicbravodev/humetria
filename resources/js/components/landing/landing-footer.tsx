import { WhenMounted } from '@inertiajs/react';
import Logo from '@/components/humetria/logo';
import FooterOperator from '@/components/landing/footer-operator';
import FooterTools from '@/components/landing/footer-tools';
import { WRAP } from '@/components/landing/landing-layout';
import SocialLinks from '@/components/landing/social-links';
import { ThemeSwitch } from '@/components/theme-switch';
import { currentYear } from '@/lib/current-year';
import { cn } from '@/lib/utils';
import { dashboard, privacyNotice, roadmap } from '@/routes';
import { index as blog } from '@/routes/blog';

const links = [
    { href: '#como-funciona', label: 'Cómo funciona' },
    { href: '#herramientas', label: 'Herramientas' },
    { href: '#confidencialidad', label: 'Confidencialidad' },
    { href: '#humi', label: 'Humi' },
];

const linkClass =
    'inline-flex min-h-11 min-w-11 items-center rounded-md text-meta text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/**
 * The logo, the sections again, the notice of privacy, the theme switch and what Humetría does and does not do.
 * `sectionBase` is the page the sections live on, for a page that is not the landing: '' keeps the jumps in this page.
 */
export default function LandingFooter({
    sectionBase = '',
    legalName = null,
    legalAddress = null,
}: {
    sectionBase?: string;
    legalName?: string | null;
    legalAddress?: string | null;
}) {
    return (
        <footer className="border-t pt-10 pb-8">
            <FooterTools />
            <div
                className={cn(
                    WRAP,
                    'grid gap-7 pt-8 md:grid-cols-[1fr_auto] md:items-center',
                )}
            >
                <div className="grid content-start gap-3">
                    <Logo className="h-7" />
                    <nav aria-label="Pie" className="flex flex-wrap gap-x-6">
                        {links.map((link) => (
                            <a
                                key={link.href}
                                href={`${sectionBase}${link.href}`}
                                className={linkClass}
                            >
                                {link.label}
                            </a>
                        ))}
                        <a
                            href={blog().url}
                            data-test="footer-blog"
                            className={linkClass}
                        >
                            Blog
                        </a>
                        <a
                            href={roadmap().url}
                            data-test="footer-roadmap"
                            className={linkClass}
                        >
                            Lo que viene
                        </a>
                        <a
                            href={privacyNotice().url}
                            data-test="footer-privacy"
                            data-track="privacy_notice_click"
                            data-track-target="footer"
                            className={linkClass}
                        >
                            Aviso de privacidad
                        </a>
                        <a href={dashboard().url} className={linkClass}>
                            Iniciar sesión
                        </a>
                    </nav>
                    <SocialLinks />
                </div>
                <div className="justify-self-start md:justify-self-end">
                    {/* The theme is the browser's to know (and the switch is a Radix group that prints a style): the server prints its frame. */}
                    <WhenMounted
                        fallback={
                            <span
                                aria-hidden
                                className="block h-[42px] w-[126px] rounded-lg border bg-muted"
                            />
                        }
                    >
                        <ThemeSwitch />
                    </WhenMounted>
                </div>
                <FooterOperator name={legalName} address={legalAddress} />
                <div className="grid gap-1.5 text-sm text-muted-foreground md:col-span-2 md:flex md:flex-wrap md:justify-between md:gap-4 md:border-t md:pt-5">
                    <p>Hecho en México · {currentYear()} Humetría</p>
                    <p>
                        Te ayudamos a reunir tus comprobantes; no certificamos
                        cumplimiento.
                    </p>
                </div>
            </div>
        </footer>
    );
}

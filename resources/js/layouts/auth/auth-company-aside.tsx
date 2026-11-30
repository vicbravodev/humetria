import type { Brand } from '@/types';

/**
 * The side of a company's own sign-in (M4): its accent's soft tone, its app icon (or its initials) on a white tile, the
 * icon again large and faint in the corner, and whose panel this is. Hidden on narrow screens, like AuthPromises.
 */
export default function AuthCompanyAside({ brand }: { brand: Brand }) {
    const icon = brand.appIcon?.any512 ?? null;

    return (
        <aside
            aria-hidden
            className="relative m-2 hidden flex-1 flex-col justify-center gap-6 overflow-hidden rounded-xl bg-accent p-16 lg:flex"
        >
            {icon !== null && (
                <img
                    src={icon}
                    alt=""
                    className="absolute -right-18 -bottom-20 size-100 opacity-20"
                />
            )}
            <span className="light relative flex size-24 items-center justify-center overflow-hidden rounded-xl bg-card text-h1 font-semibold text-foreground ring-1 ring-border">
                {icon === null ? (
                    brand.initials
                ) : (
                    <img src={icon} alt="" className="size-full" />
                )}
            </span>
            <p className="relative max-w-[420px] text-h1">
                El panel de Recursos Humanos de {brand.name}.
            </p>
        </aside>
    );
}

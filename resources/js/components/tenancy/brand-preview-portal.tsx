import Seal from '@/components/humetria/seal';
import BrandPreviewLogo from '@/components/tenancy/brand-preview-logo';
import { cn } from '@/lib/utils';
import type { BrandPage } from '@/types';

/** A miniature of the person's portal in one mode, in the company's colors: its logo, «Mi portal» and «Marcar entrada». */
export default function BrandPreviewPortal({
    name,
    page,
    mode,
}: {
    name: string;
    page: BrandPage;
    mode: 'light' | 'dark';
}) {
    const accent = page.accent?.[mode].shown;

    return (
        <div
            className={cn(
                'flex flex-col overflow-hidden rounded-lg border bg-background text-foreground',
                mode,
            )}
        >
            <div className="flex items-center justify-between gap-2 border-b bg-card px-2 py-2">
                <BrandPreviewLogo
                    name={name}
                    logo={page.logo}
                    darkLogo={page.darkLogo}
                    dark={mode === 'dark'}
                    className="h-4"
                />
                <span
                    className="shrink-0 text-caption whitespace-nowrap text-primary"
                    style={accent === undefined ? undefined : { color: accent }}
                >
                    Mi portal
                </span>
            </div>
            <div className="flex flex-col gap-1.5 px-2 py-2.5">
                <span className="h-1.5 w-[70%] rounded-full bg-border" />
                <span className="h-1.5 w-[45%] rounded-full bg-border" />
                <span
                    className="mt-1 rounded-sm bg-primary px-1 py-1.5 text-center text-caption whitespace-nowrap text-primary-foreground"
                    style={
                        accent === undefined
                            ? undefined
                            : { backgroundColor: accent }
                    }
                >
                    Marcar entrada
                </span>
            </div>
            <div className="flex justify-center pb-2">
                <Seal className="h-2.5" tone={mode} />
            </div>
        </div>
    );
}

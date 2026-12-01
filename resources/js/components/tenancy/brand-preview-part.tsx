import type { ReactNode } from 'react';

/** One part of the preview of «Marca», under its title. */
export default function BrandPreviewPart({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="flex flex-col gap-2">
            <h3 className="text-meta font-medium">{title}</h3>
            {children}
        </section>
    );
}

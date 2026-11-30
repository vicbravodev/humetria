import BrandPreviewPart from '@/components/tenancy/brand-preview-part';
import BrandPreviewHome from '@/components/tenancy/brand-preview-home';
import BrandPreviewMail from '@/components/tenancy/brand-preview-mail';
import BrandPreviewPortal from '@/components/tenancy/brand-preview-portal';
import type { BrandPage } from '@/types';

/**
 * What the brand saved looks like where the company's people meet it: their home screen, the portal in light and dark,
 * and an email. Beside
 * the cards from 1440 px; under them below that (owner's decision of 2026-11-29).
 */
export default function BrandPreview({
    name,
    page,
}: {
    name: string;
    page: BrandPage;
}) {
    return (
        <aside
            aria-label="Vista previa"
            className="flex flex-col gap-5 rounded-xl bg-muted p-4 min-[1440px]:sticky min-[1440px]:top-6"
        >
            <p className="text-caption caps text-muted-foreground">
                Vista previa
            </p>
            <BrandPreviewPart title="Pantalla de inicio">
                <BrandPreviewHome
                    icon={page.appIcon}
                    name={page.shortName ?? page.shortNameDefault}
                />
                <p className="text-caption text-muted-foreground">
                    Arriba iPhone, abajo Android.
                </p>
            </BrandPreviewPart>
            <BrandPreviewPart title="Portal, en claro y en oscuro">
                <div className="grid grid-cols-2 gap-2">
                    <BrandPreviewPortal name={name} page={page} mode="light" />
                    <BrandPreviewPortal name={name} page={page} mode="dark" />
                </div>
            </BrandPreviewPart>
            <BrandPreviewPart title="Correo">
                <BrandPreviewMail name={name} page={page} />
            </BrandPreviewPart>
        </aside>
    );
}

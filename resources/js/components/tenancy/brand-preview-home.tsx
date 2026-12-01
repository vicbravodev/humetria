import BrandPreviewHomeRow from '@/components/tenancy/brand-preview-home-row';
import type { AppIcon } from '@/types';

/** A home screen with the company's app, as iPhone (above) and Android (below) draw it. */
export default function BrandPreviewHome({
    icon,
    name,
}: {
    icon: AppIcon | null;
    name: string;
}) {
    return (
        <div className="light flex flex-col gap-3 rounded-lg bg-foreground p-3">
            <BrandPreviewHomeRow
                src={icon?.apple180 ?? '/apple-touch-icon-180.png'}
                name={name}
                round={false}
            />
            <BrandPreviewHomeRow
                src={icon?.maskable512 ?? '/app-icon-maskable-512.png'}
                name={name}
                round
            />
        </div>
    );
}

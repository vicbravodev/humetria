import { Share2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useShareVacancy } from '@/hooks/use-share-vacancy';
import { cn } from '@/lib/utils';

/** «Compartir»: the phone's share sheet, or the link copied where there is none. `compact` is the icon alone of the bar. */
export default function CareersShareButton({
    title,
    url,
    compact = false,
}: {
    title: string;
    url: string;
    compact?: boolean;
}) {
    const { result, share } = useShareVacancy(title, url);
    const label = result === 'copied' ? 'Enlace copiado' : 'Compartir';

    return (
        <Button
            type="button"
            variant="outline"
            onClick={share}
            aria-label={compact ? `${label} vacante` : undefined}
            className={cn(compact ? 'size-12 shrink-0' : 'h-11')}
        >
            <Share2 aria-hidden />
            {!compact && label}
        </Button>
    );
}

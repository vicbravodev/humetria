import { Badge } from '@/components/ui/badge';
import { OFFER_STATUS } from '@/lib/recruitment/offers';
import type { OfferVersion } from '@/types';

/** Every version of the offer of an application, the newest first, each with where it stands. */
export default function OfferVersions({
    versions,
}: {
    versions: OfferVersion[];
}) {
    return (
        <ol className="flex flex-col">
            {versions.map((version) => (
                <li
                    key={version.id}
                    className="flex items-center justify-between gap-4 border-t py-3"
                >
                    <span className="flex min-w-0 flex-col">
                        <span className="font-medium">
                            Versión {version.version}
                        </span>
                        <span className="text-sm text-muted-foreground">
                            {version.line}
                        </span>
                    </span>
                    <Badge variant={OFFER_STATUS[version.status].variant}>
                        {OFFER_STATUS[version.status].label}
                    </Badge>
                </li>
            ))}
        </ol>
    );
}

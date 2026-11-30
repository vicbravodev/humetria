import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import type { ReviewExpenseLine } from '@/types';

type Kind = ReviewExpenseLine['receipts'][number];

const ITEM =
    'h-8 rounded-md px-3 data-[state=on]:bg-card data-[state=on]:shadow-raised';

/** Over the viewer: PDF or photo against XML when the receipt has both, and the file shown to download. */
export default function ReviewViewerTools({
    file,
    hasXml,
    shown,
    href,
    onChoose,
}: {
    file: 'pdf' | 'photo' | null;
    hasXml: boolean;
    shown: Kind | null;
    href: (kind: Kind) => string;
    onChoose: (kind: Kind) => void;
}) {
    return (
        <div className="flex flex-wrap items-center gap-2">
            {hasXml && file !== null && (
                <ToggleGroup
                    type="single"
                    aria-label="Qué archivo ver"
                    value={shown ?? ''}
                    onValueChange={(value) => {
                        if (value === 'xml' || value === file) {
                            onChoose(value);
                        }
                    }}
                    className="rounded-lg bg-muted p-0.5"
                >
                    <ToggleGroupItem value={file} className={ITEM}>
                        {file === 'pdf' ? 'PDF' : 'Foto'}
                    </ToggleGroupItem>
                    <ToggleGroupItem value="xml" className={ITEM}>
                        XML
                    </ToggleGroupItem>
                </ToggleGroup>
            )}
            {shown !== null && (
                <Button variant="outline" asChild>
                    <a href={href(shown)} download>
                        <Download aria-hidden />
                        Descargar
                    </a>
                </Button>
            )}
        </div>
    );
}

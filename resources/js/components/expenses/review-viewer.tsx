import { useState } from 'react';
import ReviewViewerFile from '@/components/expenses/review-viewer-file';
import ReviewViewerSide from '@/components/expenses/review-viewer-side';
import ReviewViewerTools from '@/components/expenses/review-viewer-tools';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { previewOf, shownFile, viewerTitle } from '@/lib/expenses/review';
import type { ReviewExpenseLine } from '@/types';

type Kind = ReviewExpenseLine['receipts'][number];

/**
 * A receipt at its full size (lienzo RevisiónVisor): its PDF or its photo, or the text of its XML when it has one (switched
 * with PDF/XML), to download; beside it, what the SAT said and what the invoice says against what is claimed, and the
 * answer of accounting.
 */
export default function ReviewViewer({
    target,
    line,
    position,
    href,
    canReview,
    open,
    onOpenChange,
}: {
    target: { tenant: string; expenseRequest: string; line: string };
    line: ReviewExpenseLine;
    position: string;
    href: (kind: Kind, inline?: boolean) => string;
    canReview: boolean;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [chosen, setChosen] = useState<Kind | null>(null);
    const shown = shownFile(line.receipts, chosen);
    const title = viewerTitle(line);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="grid h-[min(1020px,calc(100dvh-2rem))] grid-rows-[auto_minmax(0,1fr)] gap-0 p-0 sm:max-w-[1080px]">
                <header className="flex flex-wrap items-center justify-between gap-3 border-b py-4 pr-14 pl-6">
                    <div className="flex min-w-0 flex-col gap-0.5">
                        <DialogDescription className="text-caption uppercase">
                            {position} · {line.category}
                        </DialogDescription>
                        <DialogTitle className="text-lg leading-7">
                            {title}
                        </DialogTitle>
                    </div>
                    <ReviewViewerTools
                        file={previewOf(line.receipts)}
                        hasXml={line.receipts.includes('xml')}
                        shown={shown}
                        href={href}
                        onChoose={setChosen}
                    />
                </header>
                <div className="grid min-h-0 overflow-auto md:grid-cols-[minmax(0,1fr)_340px] md:overflow-hidden">
                    {open && (
                        <ReviewViewerFile
                            shown={shown}
                            href={href}
                            title={title}
                        />
                    )}
                    <ReviewViewerSide
                        target={target}
                        line={line}
                        canReview={canReview}
                    />
                </div>
            </DialogContent>
        </Dialog>
    );
}

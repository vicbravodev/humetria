import { Link } from '@inertiajs/react';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { knockoutReason, knockoutText } from '@/lib/recruitment/pipeline';
import type { PipelineKnockout } from '@/types';

/**
 * Those in process who failed a knockout question: nothing rejects them on its own (R20), so RH looks at them and rejects
 * them in bulk. «Ver solo las N» narrows the board to them; «Ver todas» takes it back.
 */
export default function PipelineKnockoutNotice({
    knockout,
    only,
    all,
}: {
    knockout: PipelineKnockout;
    /** The board with only them, and the board with everyone. */
    only: string;
    all: string;
}) {
    if (knockout.count === 0 && !knockout.only) {
        return null;
    }

    return (
        <Notice
            action={
                <Button asChild variant="outline" size="sm">
                    <Link href={knockout.only ? all : only} preserveScroll>
                        {knockout.only
                            ? 'Ver todas'
                            : `Ver solo las ${knockout.count}`}
                    </Link>
                </Button>
            }
        >
            <strong>{knockoutText(knockout.count)}</strong>{' '}
            {knockoutReason(knockout.questions)} Nada se rechaza solo: revísalas
            y recházalas en lote.
        </Notice>
    );
}

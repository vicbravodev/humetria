import { Link } from '@inertiajs/react';
import { CalendarX2 } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import type { ReportShow } from '@/types';

const EMPTY: Record<ReportShow, { title: string; text: string }> = {
    all: {
        title: 'Ningún día en este periodo',
        text: 'Nadie marcó en este centro en esas fechas. Elige otro periodo o revisa el centro arriba.',
    },
    flagged: {
        title: 'Nadie con avisos',
        text: 'Ningún día de este periodo tiene avisos: el reporte está limpio en este punto.',
    },
    unconfirmed: {
        title: 'Nadie sin confirmar',
        text: 'Todas las semanas de este periodo tienen respuesta.',
    },
};

/** What an empty list of the report means, and the way back to everyone. */
export default function ReportListEmpty({
    show,
    searching,
    all,
}: {
    show: ReportShow;
    searching: boolean;
    /** The address of the list with everyone. */
    all: string;
}) {
    const empty = searching
        ? {
              title: 'Nadie con ese nombre',
              text: 'Revisa cómo lo escribiste o busca con otra parte del nombre.',
          }
        : EMPTY[show];

    return (
        <EmptyState
            icon={CalendarX2}
            title={empty.title}
            action={
                show === 'all' ? undefined : (
                    <Button asChild variant="outline">
                        <Link href={all} preserveScroll>
                            Ver a todas las personas
                        </Link>
                    </Button>
                )
            }
        >
            {empty.text}
        </EmptyState>
    );
}

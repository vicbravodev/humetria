import { Link } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';
import { show } from '@/routes/portal/hiring/applications';
import type { HiringNextInterview as Next } from '@/types';

/** «Su próxima entrevista»: when, where and for which vacancy; who it is shows after the boss confirms it is them. */
export default function HiringNextInterview({
    slug,
    interview,
}: {
    slug: string;
    interview: Next | null;
}) {
    if (interview === null) {
        return null;
    }

    return (
        <section
            aria-labelledby="next-interview"
            className="flex flex-col gap-2"
        >
            <h2
                id="next-interview"
                className="text-caption font-medium tracking-wide text-muted-foreground uppercase"
            >
                Su próxima entrevista
            </h2>
            <div className="flex flex-col gap-3 card p-4">
                <div className="flex items-center gap-3">
                    <IconTile icon={CalendarDays} />
                    <span className="flex min-w-0 flex-col">
                        <span className="font-semibold">
                            {interview.vacancyTitle}
                        </span>
                        <span className="text-muted-foreground">
                            {[interview.when, interview.location]
                                .filter((part) => part !== null)
                                .join(' · ')}
                        </span>
                    </span>
                </div>
                <Link
                    href={show.url({
                        tenant: slug,
                        application: interview.applicationId,
                    })}
                    className="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-4 font-semibold text-primary-foreground transition-colors duration-150 ease-out hover:bg-primary/90"
                >
                    Ver candidato y dar mi evaluación
                </Link>
            </div>
        </section>
    );
}

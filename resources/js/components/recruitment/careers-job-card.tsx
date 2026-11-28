import { ArrowRight, Briefcase, Clock, MapPin } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import type { CareersCard } from '@/types';

/** A vacancy on the job board: its area, title, place, mode and schedule, and its pay; the whole card opens it. */
export default function CareersJobCard({ job }: { job: CareersCard }) {
    const meta = [
        { icon: MapPin, text: job.where },
        { icon: Briefcase, text: job.mode },
        { icon: Clock, text: job.schedule },
    ];

    return (
        <a
            href={job.url}
            className="grid gap-x-8 gap-y-3 rounded-[14px] border bg-card p-[18px] text-foreground no-underline transition-colors duration-150 hover:border-primary md:grid-cols-[minmax(0,1fr)_auto] md:items-center md:px-6 md:py-5"
        >
            <span className="flex min-w-0 flex-col gap-2">
                {job.area !== null && (
                    <span>
                        <Badge variant="secondary">{job.area}</Badge>
                    </span>
                )}
                <span className="text-xl font-semibold text-primary">
                    {job.title}
                </span>
                <span className="flex flex-wrap gap-x-[18px] gap-y-1 text-base text-muted-foreground">
                    {meta.map(({ icon: Icon, text }) =>
                        text === null ? null : (
                            <span
                                key={text}
                                className="inline-flex items-center gap-1.5"
                            >
                                <Icon aria-hidden className="size-4 shrink-0" />
                                {text}
                            </span>
                        ),
                    )}
                </span>
            </span>
            <span className="flex items-center gap-5">
                <span className="flex flex-col gap-0.5 md:items-end md:text-right">
                    {job.pay !== null && (
                        <b className="text-lg font-semibold tabular-nums">
                            {job.pay}
                        </b>
                    )}
                    {job.publishedOn !== null && (
                        <span className="text-sm text-muted-foreground">
                            {job.publishedOn}
                        </span>
                    )}
                </span>
                <ArrowRight
                    aria-hidden
                    className="hidden size-[22px] shrink-0 text-primary md:block"
                />
            </span>
        </a>
    );
}

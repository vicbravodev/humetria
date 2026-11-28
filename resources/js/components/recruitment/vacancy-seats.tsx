import { seatsText } from '@/lib/recruitment/vacancies';
import { cn } from '@/lib/utils';

/** The openings of a vacancy as a bar of small segments, the filled ones in the accent, and «1 de 3 plazas cubiertas». */
export default function VacancySeats({
    filled,
    total,
}: {
    filled: number;
    total: number;
}) {
    return (
        <div className="flex items-center gap-2">
            <span aria-hidden className="inline-flex flex-wrap gap-[3px]">
                {Array.from({ length: Math.min(total, 20) }, (_, index) => (
                    <i
                        key={index}
                        className={cn(
                            'h-1.5 w-3.5 rounded-[3px]',
                            index < filled ? 'bg-primary' : 'bg-border',
                        )}
                    />
                ))}
            </span>
            <span className="text-sm text-muted-foreground">
                {seatsText(filled, total)}
            </span>
        </div>
    );
}

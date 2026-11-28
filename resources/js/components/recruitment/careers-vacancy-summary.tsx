import { Link2, MessageCircle } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useShareVacancy } from '@/hooks/use-share-vacancy';
import type { CareersVacancyProps } from '@/types';

/** The summary that stays beside the vacancy on a desk: its pay, «Postularme», and the ways to pass it on. */
export default function CareersVacancySummary({
    vacancy,
    share,
}: Pick<CareersVacancyProps, 'vacancy' | 'share'>) {
    const { result, copy } = useShareVacancy(vacancy.title, vacancy.url);
    const line = [
        vacancy.facts.salaryUnit,
        vacancy.facts.schedule,
        vacancy.facts.mode,
    ]
        .filter((part) => part !== null)
        .join(' · ');

    return (
        <aside
            aria-label="Resumen de la vacante"
            className="sticky top-[84px] hidden flex-col gap-4 rounded-[14px] border bg-card p-6 md:flex"
        >
            {vacancy.facts.salary !== null && (
                <div className="flex flex-col gap-0.5">
                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        Salario
                    </p>
                    <p className="text-[1.375rem] leading-[1.875rem] font-semibold tabular-nums">
                        {vacancy.facts.salary}
                    </p>
                    {line !== '' && (
                        <p className="text-[0.9375rem] text-muted-foreground">
                            {line}
                        </p>
                    )}
                </div>
            )}
            <Button asChild size="lg" className="h-12 w-full text-[1.0625rem]">
                <a href="#apply">Postularme</a>
            </Button>
            <p className="text-center text-[0.9375rem] text-muted-foreground">
                Le toma unos 5 minutos.
            </p>
            <div className="flex flex-col gap-2 border-t pt-4">
                <p className="text-base font-semibold">
                    ¿Conoce a alguien para este puesto?
                </p>
                <Button asChild variant="outline" className="h-11 w-full">
                    <a
                        href={share.whatsapp}
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <MessageCircle aria-hidden />
                        Compartir por WhatsApp
                    </a>
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="h-11 w-full"
                    onClick={copy}
                >
                    <Link2 aria-hidden />
                    {result === 'copied' ? 'Enlace copiado' : 'Copiar enlace'}
                </Button>
            </div>
        </aside>
    );
}

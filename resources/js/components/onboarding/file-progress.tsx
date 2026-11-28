import ProgressBar from '@/components/humetria/progress-bar';
import { progressText } from '@/lib/hiring/onboarding-files';
import type { OnboardingProgress } from '@/types';

/** «6 de 8 documentos listos», with what is left in a sentence and the bar under it. */
export default function FileProgress({
    progress,
}: {
    progress: OnboardingProgress;
}) {
    const left = progress.total - progress.done;
    const sentence =
        left === 0
            ? 'Todos los documentos obligatorios están aceptados.'
            : progress.toReview > 0
              ? `Faltan ${left}; ${progress.toReview === 1 ? '1 espera' : `${progress.toReview} esperan`} tu revisión.`
              : `Faltan ${left}: la persona los entrega desde su portal.`;

    return (
        <section className="flex flex-col gap-2.5 card p-6">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <span className="text-xl font-semibold tabular-nums">
                    {progressText(progress.done, progress.total)} listos
                </span>
                <span className="text-sm text-muted-foreground">
                    {sentence}
                </span>
            </div>
            <ProgressBar
                value={progress.done}
                max={progress.total}
                label="Documentos listos"
            />
        </section>
    );
}

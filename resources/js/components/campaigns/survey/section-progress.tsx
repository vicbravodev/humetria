import FlowProgress from '@/components/humetria/flow-progress';
import type { StepProgress } from '@/lib/survey';

/** "Guía I · Sección 1 de 4 · 1 de 6 respondidas", with the bar filled by section: progress by section, not a slow percentage. */
export default function SectionProgress({
    guide,
    progress,
}: {
    guide: string;
    progress: StepProgress;
}) {
    return (
        <div className="md:hidden">
            <FlowProgress
                label={`${guide} · Sección ${progress.section} de ${progress.sections}`}
                left={`${progress.answered} de ${progress.inSection} respondidas`}
                value={progress.section}
                max={progress.sections}
                size="portal"
            />
        </div>
    );
}

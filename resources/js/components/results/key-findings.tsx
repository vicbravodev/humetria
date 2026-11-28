import ReportCaption from '@/components/results/report-caption';
import type { Finding } from '@/lib/report-findings';
import StepNumber from '@/components/humetria/step-number';

/** The three things to read first, numbered: where the risk is, in terracotta, and what holds up, in jade. */
export default function KeyFindings({ findings }: { findings: Finding[] }) {
    return (
        <div className="flex flex-col gap-4">
            <ReportCaption>Hallazgos clave</ReportCaption>
            <ol className="flex flex-col gap-4">
                {findings.map((finding, index) => (
                    <li key={finding.title} className="flex gap-3.5">
                        <StepNumber
                            number={index + 1}
                            tone={finding.tone === 'risk' ? 'risk' : 'ok'}
                        />
                        <div className="flex flex-col gap-0.5">
                            <p className="font-semibold">{finding.title}</p>
                            <p className="text-sm text-muted-foreground">
                                {finding.detail}
                            </p>
                        </div>
                    </li>
                ))}
            </ol>
        </div>
    );
}

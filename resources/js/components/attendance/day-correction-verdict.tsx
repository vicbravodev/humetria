import Notice from '@/components/humetria/notice';

/** How the day would read with what is asked, or why its hours do not fit; it changes as the person types. */
export default function DayCorrectionVerdict({
    problem,
    preview,
}: {
    problem: string | null;
    preview: string | null;
}) {
    return (
        <div aria-live="polite" className="empty:hidden">
            {problem !== null && (
                <Notice size="portal">
                    <p>
                        <strong>Estas horas no cuadran</strong>
                    </p>
                    <p>{problem}</p>
                </Notice>
            )}
            {preview !== null && (
                <Notice tone="info" size="portal">
                    <p>
                        <strong>Así quedaría su día</strong>
                    </p>
                    <p>{preview}</p>
                </Notice>
            )}
        </div>
    );
}

import { Button } from '@/components/ui/button';

/**
 * The way forward of a step, stuck to the bottom (board QuejaTipo): what is missing to leave it, what the server refused, and
 * one wide button. The last step sends; none advances on its own.
 */
export default function StepNav({
    last,
    problem,
    refused,
    processing,
    onNext,
    onSend,
}: {
    last: boolean;
    problem: string | undefined;
    /** What the server refused when it was sent, in its words. */
    refused: string[];
    processing: boolean;
    onNext: () => void;
    onSend: () => void;
}) {
    const said = problem === undefined ? refused : [problem, ...refused];

    return (
        <>
            {said.length > 0 && (
                <ul
                    role="alert"
                    className="flex flex-col gap-1 text-sm text-destructive"
                >
                    {said.map((text) => (
                        <li key={text}>{text}</li>
                    ))}
                </ul>
            )}
            <Button
                loading={processing}
                type="button"
                size="lg"
                className="w-full"
                onClick={last ? onSend : onNext}
            >
                {last ? 'Enviar queja' : 'Continuar'}
            </Button>
        </>
    );
}

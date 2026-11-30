import { cn } from '@/lib/utils';
import type { QuestionBodyProps } from '@/types';

/** A question answered in writing: one line, or a paragraph. */
export default function TextBody({ question }: QuestionBodyProps) {
    return (
        <>
            <div
                aria-hidden
                className={cn(
                    'flex items-start rounded-md border px-3 py-2.5 text-muted-foreground',
                    question.type === 'long_text' ? 'min-h-24' : 'min-h-10',
                )}
            >
                La persona escribe aquí
            </div>
            <p className="text-sm text-muted-foreground">
                En una aplicación anónima, RH lee los textos desde 10
                respuestas, en orden alfabético y nunca por área.
            </p>
        </>
    );
}

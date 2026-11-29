import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useSurveyTexts } from '@/hooks/use-survey-texts';

/**
 * The texts of an open question, ten at a time and in alphabetical order: never in the one they arrived nor by group, and
 * with nothing that says who wrote them. They are read apart from the page, so the recording masks them.
 */
export default function TextsCard({
    url,
    question,
    total,
}: {
    url: string;
    question: string;
    total: number;
}) {
    const { texts, page, setPage } = useSurveyTexts(url, question);

    return (
        <div className="flex flex-col gap-4">
            <p className="text-sm text-muted-foreground">
                {total} comentarios de toda la aplicación, en orden alfabético:
                no en el que llegaron ni por grupo.
            </p>
            {texts === undefined && (
                <p className="text-sm text-muted-foreground">
                    Cargando comentarios…
                </p>
            )}
            {texts === null && (
                <p className="text-sm text-muted-foreground">
                    No se pudieron leer los comentarios. Vuelve a cargar la
                    página.
                </p>
            )}
            {texts != null && (
                <>
                    <ul className="ph-mask grid gap-3 md:grid-cols-2">
                        {texts.texts.map((text, position) => (
                            // The text is all there is of a comment: its place in the page tells them apart.
                            <li key={`${texts.currentPage}-${position}`}>
                                <blockquote className="border-l-2 border-primary pl-4 leading-relaxed text-pretty">
                                    {text}
                                </blockquote>
                            </li>
                        ))}
                    </ul>
                    {texts.lastPage > 1 && (
                        <nav
                            aria-label="Páginas de comentarios"
                            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2"
                        >
                            <p className="text-sm text-muted-foreground tabular-nums">
                                {texts.from ?? 0}–{texts.to ?? 0} de{' '}
                                {texts.total} · Página {texts.currentPage} de{' '}
                                {texts.lastPage}
                            </p>
                            <div className="flex gap-2">
                                <Button
                                    variant="outline"
                                    disabled={page <= 1}
                                    onClick={() => setPage(page - 1)}
                                >
                                    <ChevronLeft aria-hidden />
                                    Anteriores
                                </Button>
                                <Button
                                    variant="outline"
                                    disabled={page >= texts.lastPage}
                                    onClick={() => setPage(page + 1)}
                                >
                                    Siguientes
                                    <ChevronRight aria-hidden />
                                </Button>
                            </div>
                        </nav>
                    )}
                </>
            )}
        </div>
    );
}

import Pagination from '@/components/humetria/pagination';
import Quote from '@/components/humetria/quote';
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
    const { texts, setPage } = useSurveyTexts(url, question);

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
                                <Quote>{text}</Quote>
                            </li>
                        ))}
                    </ul>
                    <Pagination
                        label="Páginas de comentarios"
                        pinned={false}
                        page={{
                            from: texts.from,
                            to: texts.to,
                            total: texts.total,
                            current_page: texts.currentPage,
                            last_page: texts.lastPage,
                        }}
                        onPage={setPage}
                    />
                </>
            )}
        </div>
    );
}

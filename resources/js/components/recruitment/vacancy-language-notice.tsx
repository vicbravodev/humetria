import Notice from '@/components/humetria/notice';

/** R5: before publishing, the phrases the last analysis flagged that are still in the vacancy. A warning, never a block. */
export default function VacancyLanguageNotice({
    flagged,
}: {
    flagged: number;
}) {
    if (flagged === 0) {
        return null;
    }

    return (
        <Notice>
            <strong>Revisa el lenguaje antes de publicar.</strong>{' '}
            {flagged === 1
                ? 'El análisis marcó 1 frase que sigue en la vacante.'
                : `El análisis marcó ${flagged} frases que siguen en la vacante.`}
        </Notice>
    );
}

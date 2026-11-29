import Notice from '@/components/humetria/notice';

/** What to read before answering: the instructions of Apéndice 3 and that answering does not shift responsibility (C-11). */
export default function ChecklistIntro({
    workplace,
    instructions,
    notice,
}: {
    workplace: string;
    instructions: string;
    notice: string;
}) {
    return (
        <header className="grid gap-3">
            <h1 className="text-title-portal">
                Lista de verificación de su lugar de trabajo
            </h1>
            <p className="text-base text-muted-foreground">{workplace}</p>
            <p className="whitespace-pre-line">{instructions}</p>
            <Notice tone="info" size="portal">
                {notice}
            </Notice>
        </header>
    );
}

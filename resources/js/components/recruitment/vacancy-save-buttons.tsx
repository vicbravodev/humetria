import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import VacancyLanguageNotice from '@/components/recruitment/vacancy-language-notice';
import type { VacancyStatus } from '@/types';

/**
 * The buttons of the editor: save it as it is and, while it is not out, save and publish it. When the last analysis flagged
 * phrases still in the vacancy it says so before publishing (R5): a warning, never a block.
 */
export default function VacancySaveButtons({
    status,
    flagged,
    processing,
    error,
}: {
    /** The state of the vacancy; null for a new one. */
    status: VacancyStatus | null;
    /** The phrases the last analysis flagged that are still in the saved vacancy. */
    flagged: number;
    processing: boolean;
    error?: string | undefined;
}) {
    const draft = status === null || status === 'draft';
    const publishable = draft || status === 'paused';

    return (
        <>
            {publishable && <VacancyLanguageNotice flagged={flagged} />}
            {error !== undefined && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            <div className="flex flex-wrap justify-end gap-3 xl:flex-col xl:items-stretch">
                <Button
                    type="submit"
                    variant={publishable ? 'outline' : 'default'}
                    disabled={processing}
                    className="max-sm:h-11 max-sm:flex-1"
                >
                    {draft ? 'Guardar borrador' : 'Guardar cambios'}
                </Button>
                {publishable && (
                    <Button
                        type="submit"
                        name="publish"
                        value="1"
                        disabled={processing}
                        className="max-sm:h-11 max-sm:flex-1"
                    >
                        {processing && <Spinner />}
                        Publicar vacante
                    </Button>
                )}
            </div>
        </>
    );
}

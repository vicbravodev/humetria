import VacancySaveButtons from '@/components/recruitment/vacancy-save-buttons';
import type { VacancyEditorProps } from '@/types';

const SECTIONS = [
    { id: 'vacancy-job', title: 'Puesto' },
    { id: 'vacancy-salary', title: 'Salario' },
    { id: 'vacancy-profile', title: 'Perfil y criterios' },
    { id: 'vacancy-questions', title: 'Preguntas al postularse' },
    { id: 'vacancy-team', title: 'Equipo' },
    { id: 'vacancy-publication', title: 'Publicación' },
];

/**
 * Saving the whole editor, always in sight: fixed at the foot of the screen while the sections scroll (above the menu bar
 * of a phone), and from 1280 px in the column beside them, under an index of its sections. One set of buttons saves
 * every section.
 */
export default function VacancySaveBar({
    page,
    processing,
    error,
}: {
    page: VacancyEditorProps;
    processing: boolean;
    error?: string | undefined;
}) {
    const flagged =
        page.analysis?.findings.filter(
            (finding) => finding.phrase !== null && !finding.addressed,
        ).length ?? 0;

    return (
        <aside className="sticky bottom-[calc(var(--tab-bar-clearance)+3.75rem)] z-20 flex flex-col gap-4 md:bottom-20 xl:top-24 xl:bottom-auto">
            <nav
                aria-label="Secciones de la vacante"
                className="hidden flex-col gap-1 xl:flex"
            >
                {SECTIONS.map((section) => (
                    <a
                        key={section.id}
                        href={`#${section.id}`}
                        className="rounded-md px-3 py-1.5 text-sm text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        {section.title}
                    </a>
                ))}
            </nav>
            <div className="flex flex-col gap-3 card p-3 shadow-float xl:p-4 xl:shadow-none">
                <VacancySaveButtons
                    status={page.vacancy === null ? null : page.vacancy.status}
                    flagged={flagged}
                    processing={processing}
                    error={error}
                />
            </div>
        </aside>
    );
}

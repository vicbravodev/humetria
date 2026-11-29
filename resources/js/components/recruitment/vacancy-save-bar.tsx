import VacancySaveButtons from '@/components/recruitment/vacancy-save-buttons';
import { BLANK_VACANCY, savedSections } from '@/lib/recruitment/vacancy-form';
import type { VacancyEditorProps } from '@/types';

const SECTIONS = [
    { id: 'vacancy-job', title: 'Puesto' },
    { id: 'vacancy-salary', title: 'Salario' },
    { id: 'vacancy-profile', title: 'Perfil y criterios' },
    { id: 'vacancy-questions', title: 'Preguntas al postularse' },
    { id: 'vacancy-team', title: 'Equipo' },
    { id: 'vacancy-publication', title: 'Publicación' },
    { id: 'vacancy-kits', title: 'Kits de entrevista' },
];

/**
 * Saving the whole editor, always in sight: fixed at the foot of the screen while the sections scroll (above the menu bar
 * of a phone), and from 1280 px in the column beside them, under an index of its sections with how each stands as saved. One set of buttons saves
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

    const states = savedSections(page.vacancy ?? BLANK_VACANCY, {
        criteria: page.criteria.length,
        questions: page.questions.length,
        kits: {
            stages: page.kits.length,
            ready: page.kits.filter((kit) => kit.questions.length > 0).length,
        },
    });

    return (
        <aside className="sticky bottom-[calc(var(--tab-bar-clearance)+3.75rem)] z-20 flex flex-col gap-4 md:bottom-20 xl:top-24 xl:bottom-auto">
            <nav
                aria-label="Secciones de la vacante"
                className="hidden flex-col gap-1 xl:flex"
            >
                <p className="px-3 pb-1 text-caption text-muted-foreground">
                    Según lo guardado
                </p>
                {SECTIONS.filter(
                    (section) =>
                        section.id !== 'vacancy-kits' ||
                        states[section.id] !== undefined,
                ).map((section) => (
                    <a
                        key={section.id}
                        href={`#${section.id}`}
                        className="flex items-baseline justify-between gap-2 rounded-md px-3 py-1.5 text-sm transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        <span className="min-w-0">{section.title}</span>
                        {states[section.id] !== undefined && (
                            <span className="shrink-0 text-caption whitespace-nowrap text-muted-foreground">
                                {states[section.id]}
                            </span>
                        )}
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

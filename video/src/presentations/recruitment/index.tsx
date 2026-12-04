import { FilmView, prepare } from '../../kit/film';
import type { Presentation } from '../../kit/schema';
import type { ThemeName } from '../../kit/themes';
import { FORMAT_16x9, FPS } from '../../kit/tokens';
import manifest from '../../../voice/manifest.recruitment.angie.json';
import script from './script.json';
import { HireScene, InterviewScene, RequisitionScene, StagesScene } from './scenes';

export const recruitment: Presentation = {
    id: 'Recruitment',
    title: 'Reclutamiento en cuatro pasos',
    goal: 'El jefe pide la plaza desde su portal y RH publica la vacante en la página de empleos; cada candidato avanza por etapas solo cuando alguien lo mueve; cada entrevista tiene su kit y su calificación; al contratar, la persona entra a la plantilla sin capturarla otra vez.',
    ...FORMAT_16x9,
    fps: FPS,
    outro: script.outro,
    frame: script.frame,
    lines: script.lines,
    manifest: manifest.lines,
    scenes: [
        { id: 'requisition', lineId: 'requisition', evidence: ['app/Modules/Recruitment/README.md («Contratación» del jefe: pedir requisiciones; página de empleos /empleos/{empresa})', 'public/images/tools/recruitment-01-requisitions (Aprobar crea la vacante), recruitment-10-requisition-mobile («Pedir una plaza», «Esperando a RH»)'], component: RequisitionScene },
        { id: 'stages', lineId: 'stages', evidence: ['resources/js/components/recruitment/pipeline-bulk-bar.tsx, candidate-profile-move.tsx («Mover a…»; el historial guarda quién lo movió)', 'public/images/tools/recruitment-03-pipeline (etapas; «Una postulación avanza solo cuando alguien la mueve»)'], component: StagesScene },
        { id: 'interview', lineId: 'interview', evidence: ['resources/js/components/recruitment/interview-kit-*.tsx (kit de entrevista por etapa)', 'public/images/tools/recruitment-05-scorecard («Cada quien manda la suya sin ver las demás. Calificación de 1 a 4»)'], component: InterviewScene },
        { id: 'hire', lineId: 'hire', evidence: ['resources/js/components/recruitment/candidate-hire-button.tsx («Contratar» tras la oferta aceptada)', 'app/Modules/Recruitment/README.md (contratar usa Organization\\Contracts\\Hires)'], component: HireScene },
    ],
};

export const recruitmentTimeline = prepare(recruitment);

export const RecruitmentFilm = ({ theme, probe }: { theme: ThemeName; probe?: boolean | undefined }) => <FilmView p={recruitment} timeline={recruitmentTimeline} theme={theme} probe={probe} />;

import { FilmView, prepare } from '../../kit/film';
import type { Presentation } from '../../kit/schema';
import type { ThemeName } from '../../kit/themes';
import { FORMAT_16x9, FPS } from '../../kit/tokens';
import manifest from '../../../voice/manifest.surveys.angie.json';
import script from './script.json';
import { BuildScene, ChannelsScene, NoticeScene, ResultsScene } from './scenes';

export const surveys: Presentation = {
    id: 'Surveys',
    title: 'Encuestas en cuatro pasos',
    goal: 'RH arma una encuesta con sus propias preguntas, la aplica por enlace, QR o tableta, quien contesta lee antes si su respuesta lleva nombre, y en una anónima RH ve solo los grupos que llegan al mínimo de la empresa.',
    ...FORMAT_16x9,
    fps: FPS,
    outro: script.outro,
    frame: script.frame,
    lines: script.lines,
    manifest: manifest.lines,
    scenes: [
        { id: 'build', lineId: 'build', evidence: ['public/images/tools/surveys-01-builder (constructor con vista previa en celular)', 'public/images/tools/surveys-10-respond-mobile («El comedor», escala de 1 a 5)'], component: BuildScene },
        { id: 'channels', lineId: 'channels', evidence: ['app/Modules/Surveys/README.md (enlace personal, enlace abierto, QR o tableta)', 'public/images/tools/surveys-04-channels («Comedor de planta», Enlace y QR, Modo tableta)'], component: ChannelsScene },
        { id: 'notice', lineId: 'notice', evidence: ['app/Modules/Surveys/Support/RespondPage.php (ANONYMOUS_NOTICE, IDENTIFIED_NOTICE, textos literales)', 'CLAUDE.md#Privacidad (el modo se lee antes de empezar)'], component: NoticeScene },
        { id: 'results', lineId: 'results', evidence: ['app/Modules/Surveys/README.md («Qué garantiza el anonimato»: mínimo de la empresa congelado al lanzar, supresión complementaria, sin decir cuántos tiene un grupo oculto, resultados solo al cerrar; enlace abierto y tableta no se cortan por grupo)', 'CLAUDE.md#Privacidad (mínimo de 1 a 50, lo cambia el dueño)'], component: ResultsScene },
    ],
};

export const surveysTimeline = prepare(surveys);

export const SurveysFilm = ({ theme, probe }: { theme: ThemeName; probe?: boolean | undefined }) => <FilmView p={surveys} timeline={surveysTimeline} theme={theme} probe={probe} />;

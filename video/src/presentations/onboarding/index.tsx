import { FilmView, prepare } from '../../kit/film';
import type { Presentation } from '../../kit/schema';
import type { ThemeName } from '../../kit/themes';
import { FORMAT_16x9, FPS } from '../../kit/tokens';
import manifest from '../../../voice/manifest.onboarding.angie.json';
import script from './script.json';
import { ContractScene, FileScene, ReviewScene, UploadScene } from './scenes';

export const onboarding: Presentation = {
    id: 'Onboarding',
    title: 'Ingreso de personal en cuatro pasos',
    goal: 'Cuando alguien entra se abre su expediente con los documentos que pide la empresa; la persona los sube desde su portal; RH acepta cada uno o lo regresa con su motivo; y el contrato del artículo 25 se arma con la oferta aceptada, listo para imprimir y firmar.',
    ...FORMAT_16x9,
    fps: FPS,
    outro: script.outro,
    frame: script.frame,
    lines: script.lines,
    manifest: manifest.lines,
    scenes: [
        { id: 'file', lineId: 'file', evidence: ['app/Modules/Onboarding/README.md («Cuándo se abre un expediente»; catálogo por omisión: INE, CURP, constancia fiscal, NSS, domicilio, acta, cuenta para nómina)', 'public/images/tools/onboarding-01-files'], component: FileScene },
        { id: 'upload', lineId: 'upload', evidence: ['public/images/tools/onboarding-10-portal-mobile («Mi ingreso», «Tome una foto o suba el archivo»)', 'routes/onboarding-portal.php'], component: UploadScene },
        { id: 'review', lineId: 'review', evidence: ['public/images/tools/onboarding-02-file (Aceptar y Rechazar por documento; motivo del rechazo)', 'public/images/tools/onboarding-10-portal-mobile («Hay que cambiarlo», «Recursos Humanos dice: …»)'], component: ReviewScene },
        { id: 'contract', lineId: 'contract', evidence: ['app/Modules/Onboarding/README.md (contrato con la oferta aceptada; no se imprime mientras falte una fracción; firma en papel)', 'public/images/tools/onboarding-04-contract (fracciones I a X)'], component: ContractScene },
    ],
};

export const onboardingTimeline = prepare(onboarding);

export const OnboardingFilm = ({ theme, probe }: { theme: ThemeName; probe?: boolean | undefined }) => <FilmView p={onboarding} timeline={onboardingTimeline} theme={theme} probe={probe} />;

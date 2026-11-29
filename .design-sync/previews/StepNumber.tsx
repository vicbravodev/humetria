import { StepNumber } from 'humetria';

export const Tones = () => (
    <div className="flex items-center gap-3">
        <StepNumber number={1} tone="done" />
        <StepNumber number={2} tone="current" />
        <StepNumber number={3} tone="pending" />
        <StepNumber number={4} />
        <StepNumber number="A" tone="risk" />
        <StepNumber number="B" tone="ok" />
    </div>
);

export const Sizes = () => (
    <div className="flex items-center gap-3">
        <StepNumber number={1} size="sm" />
        <StepNumber number={1} />
        <StepNumber number={1} size="lg" />
    </div>
);

export const InAList = () => (
    <ol className="grid gap-3 text-sm">
        <li className="flex items-center gap-3">
            <StepNumber number={1} tone="done" /> Cargar a tu gente
        </li>
        <li className="flex items-center gap-3 font-medium">
            <StepNumber number={2} tone="current" /> Lanzar la evaluación
        </li>
        <li className="flex items-center gap-3 text-muted-foreground">
            <StepNumber number={3} tone="pending" /> Publicar resultados
        </li>
    </ol>
);

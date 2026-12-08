import {
    FileText,
    Fingerprint,
    MousePointerClick,
    Smartphone,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';

type Step = { icon: LucideIcon; title: string; detail: string };

const STEPS: Step[] = [
    {
        icon: Fingerprint,
        title: 'Cree su llave',
        detail: 'Huella o rostro de este teléfono',
    },
    {
        icon: Smartphone,
        title: 'Póngala en su inicio',
        detail: 'Se abre como app, con avisos',
    },
];

/** The third step: their first entry, or their documents for someone who is joining. */
const LAST: Record<'attendance' | 'onboarding', Step> = {
    attendance: {
        icon: MousePointerClick,
        title: 'Marque su primera entrada',
        detail: 'Desde su inicio, con un solo toque',
    },
    onboarding: {
        icon: FileText,
        title: 'Entregue sus documentos',
        detail: 'Desde «Mi ingreso»',
    },
};

/**
 * What a person sees the first time, with the link RH issued: three steps (the last, their documents when they are joining) and that it is done once. It names nobody (the link
 * is the only thing that says who it is for, and only once it is spent).
 */
export default function LinkFirstUse({
    firstStep,
    appCode,
}: {
    firstStep: 'attendance' | 'onboarding';
    /** The link's short code, for whoever uses the app instead of this page. */
    appCode: string | null;
}) {
    return (
        <div className="flex w-full max-w-md flex-col gap-6">
            <div className="flex flex-col gap-1.5">
                <h1 className="text-title-portal">Le damos la bienvenida</h1>
                <p className="text-lead text-muted-foreground">
                    Son tres pasos y se hacen una sola vez.
                </p>
            </div>
            <ol className="flex flex-col gap-3">
                {[...STEPS, LAST[firstStep]].map((step, index) => (
                    <li
                        key={step.title}
                        className="flex items-center gap-3.5 card p-6"
                    >
                        <IconTile icon={step.icon} />
                        <span className="flex min-w-0 flex-col">
                            <span className="text-base font-semibold">
                                {index + 1}. {step.title}
                            </span>
                            <span className="text-base text-muted-foreground">
                                {step.detail}
                            </span>
                        </span>
                    </li>
                ))}
            </ol>
            <p className="text-center text-base text-muted-foreground">
                Su huella, su rostro o su PIN nunca salen del teléfono
            </p>
            {appCode !== null && (
                <div className="flex flex-col items-center gap-1 card p-6 text-center">
                    <span className="text-base font-semibold">
                        ¿Usa la app de Humetría?
                    </span>
                    <span className="text-base text-muted-foreground">
                        En lugar de «Continuar», escriba este código en la app:
                    </span>
                    <span className="font-mono text-title-portal select-all">
                        {appCode}
                    </span>
                </div>
            )}
        </div>
    );
}

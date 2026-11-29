import type { ReactNode } from 'react';

/** «¿Qué hago?»: what the person does next, said plainly in a card (lienzo PortalVencido). */
export default function PortalWhatNow({
    icon,
    children,
}: {
    icon?: ReactNode;
    children: ReactNode;
}) {
    return (
        <div className="flex items-start gap-3 card p-4">
            {icon}
            <p className="flex flex-col gap-1.5">
                {icon === undefined && (
                    <span className="font-semibold">¿Qué hago?</span>
                )}
                <span className="text-muted-foreground">{children}</span>
            </p>
        </div>
    );
}

import type { ReactNode } from 'react';
import PublicFrame from '@/components/public-frame';

/**
 * The page of the people (board V4-Pagina-Personas), on a phone first, in the public frame: whose company speaks with the
 * way to another center at its right in place of «Confidencial» (the page collects nothing), the page, and at its end
 * where the person's own procedures are and that nobody's visit is kept (criterio C-55).
 */
export default function WorkersShell({
    company,
    aside = null,
    children,
}: {
    company: string;
    /** What goes at the right of the bar: «Otro centro», when there is one. */
    aside?: ReactNode;
    children: ReactNode;
}) {
    return (
        <PublicFrame company={company} aside={aside}>
            <div className="flex w-full flex-col items-center gap-8 text-base leading-6">
                {children}
                <p className="max-w-xl text-center text-base text-muted-foreground">
                    Sus trámites personales (vacaciones, confirmaciones) están
                    en su portal: entre con su llave o desde un correo de su
                    empresa.{' '}
                    <span className="block">
                        Sin cuenta ni registro: no guardamos quién visita esta
                        página.
                    </span>
                </p>
            </div>
        </PublicFrame>
    );
}

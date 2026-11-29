import { Building2 } from 'lucide-react';
import type { ReactNode } from 'react';
import EmptyState from '@/components/humetria/empty-state';

/** An account that pays no company yet. */
export default function AccountCompaniesEmpty({
    link,
}: {
    /** «Vincular empresa», for whoever may. */
    link: ReactNode;
}) {
    return (
        <EmptyState
            icon={Building2}
            title="Esta cuenta aún no paga ninguna empresa"
            action={link}
        >
            Vincula una empresa para asignarle un plan y saber cuánto cuesta.
        </EmptyState>
    );
}

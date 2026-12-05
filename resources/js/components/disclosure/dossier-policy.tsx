import DossierSection from '@/components/disclosure/dossier-section';
import { countOf } from '@/lib/plural';
import type { DossierProps } from '@/types';

/** The policy in force of the dossier: its version and day, the acknowledgments as a count and by how they were given. */
export default function DossierPolicy({
    policy,
    acknowledgments,
    levels,
}: Pick<DossierProps, 'policy' | 'acknowledgments' | 'levels'>) {
    return (
        <DossierSection title="Política de prevención (5.1)">
            {policy === null ? (
                <p>Sin política publicada para este centro.</p>
            ) : (
                <p>
                    Versión {policy.version}, publicada el {policy.publishedOn}.
                    Declara los incisos{' '}
                    {policy.covers.length === 0
                        ? 'ninguno'
                        : policy.covers.join(', ')}{' '}
                    del numeral 5.1.
                </p>
            )}
            {acknowledgments !== null && (
                <p>
                    Acuses de lectura (no los pide la norma):{' '}
                    {acknowledgments.confirmed} de{' '}
                    {countOf(
                        acknowledgments.active,
                        'persona activa',
                        'personas activas',
                    )}
                    .
                </p>
            )}
            {levels !== null && (
                <p>
                    {levels}. Cada acta de firma se verifica con su folio y su
                    código QR.
                </p>
            )}
        </DossierSection>
    );
}

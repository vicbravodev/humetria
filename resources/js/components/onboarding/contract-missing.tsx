import Notice from '@/components/humetria/notice';
import ContractFractions from '@/components/onboarding/contract-fractions';
import type { ContractFraction } from '@/types';

/**
 * The contract while a fraction is missing (artboard estado-contrato-bloqueado): which one and what it misses, who
 * captures it, and the ten fractions with their state. Nothing to print.
 */
export default function ContractMissing({
    missing,
    fractions,
}: {
    missing: { number: string; text: string; byPerson: boolean };
    fractions: ContractFraction[];
}) {
    return (
        <>
            <Notice>
                <strong>
                    Falta la fracción {missing.number}: {missing.text}.
                </strong>{' '}
                Sin eso no se puede imprimir.{' '}
                {missing.byPerson
                    ? 'La persona lo captura en «Mi ingreso».'
                    : 'Escríbelo en «Completar contrato».'}
            </Notice>
            <ContractFractions fractions={fractions} />
        </>
    );
}

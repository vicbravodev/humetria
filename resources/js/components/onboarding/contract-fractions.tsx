import { Badge } from '@/components/ui/badge';
import type { ContractFraction } from '@/types';

/** The ten fractions of art. 25 and whether each is ready (artboard estado-contrato-bloqueado), while one is missing. */
export default function ContractFractions({
    fractions,
}: {
    fractions: ContractFraction[];
}) {
    return (
        <ol aria-label="Fracciones del artículo 25" className="card px-6 py-2">
            {fractions.map((fraction) => (
                <li
                    key={fraction.number}
                    className="grid min-h-13 grid-cols-[3rem_minmax(0,1fr)] items-center gap-3 border-b py-2 last:border-b-0 sm:grid-cols-[3rem_minmax(0,1fr)_auto]"
                >
                    <span className="font-semibold">{fraction.number}</span>
                    <span>{fraction.title}</span>
                    <span className="col-start-2 sm:col-start-auto">
                        {fraction.missing === null ? (
                            <Badge variant="success">Listo</Badge>
                        ) : (
                            <Badge
                                variant="warning"
                                className="h-auto min-h-[26px] py-1 whitespace-normal"
                            >
                                Falta {fraction.missing}
                            </Badge>
                        )}
                    </span>
                </li>
            ))}
        </ol>
    );
}

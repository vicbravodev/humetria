import type { ContractActa } from '@/types';

/**
 * How the acknowledgement in force was signed, under the header of «Contrato»: «{level} · folio {folio}» and the link to
 * print its acta; one made with the key before the actas, its level alone. The folio and the link never break inside.
 */
export default function ContractActa({ acta }: { acta: ContractActa }) {
    return (
        <p className="text-meta text-muted-foreground">
            Acuse: {acta.level}
            {acta.folio !== null && (
                <>
                    {' · '}
                    <span className="whitespace-nowrap">
                        folio {acta.folio}
                    </span>
                </>
            )}
            {acta.url !== null && (
                <>
                    {' · '}
                    <a
                        href={acta.url}
                        target="_blank"
                        rel="noreferrer"
                        className="touch-hit rounded-sm whitespace-nowrap text-primary underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        Ver el acta
                    </a>
                </>
            )}
        </p>
    );
}

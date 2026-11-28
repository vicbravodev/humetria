import { FileText } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';
import ContractDocument from '@/components/onboarding/contract-document';
import PortalContractSign from '@/components/onboarding/portal-contract-sign';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import type { MyContractSheet } from '@/types';

/**
 * «4. Su contrato» of «Mi ingreso» (artboard mi-ingreso): the person reads their contract, the same text RH prints, and
 * signs with their key that they received and read it. The acknowledgement does not stand for their signature on paper.
 */
export default function PortalContract({ sheet }: { sheet: MyContractSheet }) {
    return (
        <section aria-labelledby="my-contract" className="flex flex-col gap-3">
            <h2 id="my-contract" className="text-xl font-semibold">
                4. Su contrato
            </h2>
            {sheet.printable ? (
                <article className="flex flex-col gap-3 card p-4">
                    <div className="flex items-center gap-3">
                        <IconTile icon={FileText} />
                        <span className="flex flex-col">
                            <span className="font-semibold">
                                Contrato individual de trabajo
                            </span>
                            {sheet.kind !== null && (
                                <span className="text-muted-foreground">
                                    {sheet.kind}
                                </span>
                            )}
                        </span>
                    </div>
                    <Collapsible className="flex flex-col gap-3">
                        <CollapsibleTrigger asChild>
                            <Button
                                variant="outline"
                                className="h-12 w-full text-base"
                            >
                                Leer mi contrato
                            </Button>
                        </CollapsibleTrigger>
                        <CollapsibleContent className="flex flex-col gap-4 rounded-lg border p-4 leading-relaxed">
                            <ContractDocument
                                contract={sheet.contract}
                                worker={sheet.worker}
                            />
                        </CollapsibleContent>
                    </Collapsible>
                    <p className="rounded-lg bg-accent p-3">
                        Este acuse confirma que recibió y leyó su contrato; no
                        sustituye su firma en papel.
                    </p>
                    <PortalContractSign sheet={sheet} />
                </article>
            ) : (
                <p className="card p-4 text-muted-foreground">
                    Su contrato aparecerá aquí para leerlo y firmar su acuse en
                    cuanto tenga todos sus datos.
                </p>
            )}
        </section>
    );
}

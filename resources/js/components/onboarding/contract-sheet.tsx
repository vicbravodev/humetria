import Notice from '@/components/humetria/notice';
import ContractDocument from '@/components/onboarding/contract-document';
import PrintLetterhead from '@/components/print-letterhead';
import { shortDate } from '@/lib/calendar-date';
import type { ContractText } from '@/types';

/**
 * The contract ready to print (artboard contrato): the notice that only the paper signature counts, which does not print,
 * and the sheet with the company's letterhead on paper, its ten fractions and the lines to sign.
 */
export default function ContractSheet({
    contract,
    worker,
    issuedOn,
}: {
    contract: ContractText;
    worker: string;
    issuedOn: string;
}) {
    return (
        <>
            <div className="print:hidden">
                <Notice>
                    <strong>
                        La firma en papel es la que vale ante la autoridad
                        laboral.
                    </strong>{' '}
                    El acuse con su llave en el portal solo confirma que recibió
                    y leyó su contrato. Este aviso no se imprime.
                </Notice>
            </div>
            <article
                aria-label="Hoja del contrato"
                className="flex w-full max-w-[816px] flex-col gap-5 rounded-sm border bg-card px-6 py-10 leading-relaxed [page:dossier] md:px-18 md:pt-14 md:pb-18 print:max-w-none print:border-0 print:p-0"
            >
                <PrintLetterhead
                    center={contract.center ?? ''}
                    issued={shortDate(issuedOn)}
                />
                <ContractDocument
                    contract={contract}
                    worker={worker}
                    signatures
                />
            </article>
        </>
    );
}

import type { ContractText } from '@/types';

/**
 * The text of a contract of art. 25 LFT (artboard contrato): its title, who celebrates it, fractions I to X, and where and
 * how it is signed. Every word comes written from the server, so what RH prints and what the person reads are the same.
 * `signatures` adds the lines to sign on paper.
 */
export default function ContractDocument({
    contract,
    worker,
    signatures = false,
}: {
    contract: ContractText;
    worker: string;
    signatures?: boolean;
}) {
    return (
        <>
            <h2 className="text-[1.375rem] leading-[1.875rem] font-semibold text-balance">
                {contract.title}
            </h2>
            <p>{contract.intro}</p>
            <ol className="flex flex-col gap-3.5">
                {contract.fractions.map((fraction) => (
                    <li
                        key={fraction.number}
                        className="grid grid-cols-[3rem_minmax(0,1fr)] gap-2"
                    >
                        <span className="font-semibold">
                            {fraction.number}.
                        </span>
                        <span className="whitespace-pre-line">
                            <strong className="font-semibold">
                                {fraction.title}.
                            </strong>{' '}
                            {fraction.body}
                        </span>
                    </li>
                ))}
            </ol>
            <p>{contract.closing}</p>
            {signatures && (
                <div className="mt-14 grid break-inside-avoid grid-cols-2 gap-12 text-center text-sm">
                    <p className="border-t border-foreground pt-2">
                        Por {contract.employer}
                    </p>
                    <p className="border-t border-foreground pt-2">
                        {worker}
                        <br />
                        La persona trabajadora
                    </p>
                </div>
            )}
        </>
    );
}

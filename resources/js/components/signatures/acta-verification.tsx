import { Head } from '@inertiajs/react';
import { ShieldAlert, ShieldCheck } from 'lucide-react';
import PersonFrame from '@/components/person-frame';
import ToneTile from '@/components/humetria/tone-tile';
import type { VerifyProps } from '@/types';

/**
 * The public page of an acta (board «Verificación pública»): whether it verifies, and the few facts that identify it, under
 * the company's brand; never the text, the stroke nor the full name.
 */
export default function ActaVerification({ acta, verdict }: VerifyProps) {
    const facts: [string, string][] = [
        ['Empresa', acta.company],
        ['Tipo de documento', acta.kind],
        ['Fecha y hora', acta.signedAt],
        ['Método', acta.method],
        ['Firmante', acta.signer],
    ];

    return (
        <PersonFrame
            company={acta.company}
            area={{ icon: ShieldCheck, label: 'Verificación' }}
            seal="verificacion"
        >
            <Head title="Verificación de firma" />
            <section className="flex w-full max-w-md flex-col items-center gap-3 text-center">
                <ToneTile
                    icon={verdict.verifies ? ShieldCheck : ShieldAlert}
                    tone={verdict.verifies ? 'ok' : 'blocked'}
                    size="lg"
                />
                <h1 className="text-h1 text-balance">{verdict.title}</h1>
                <p className="text-base text-pretty text-muted-foreground">
                    {verdict.detail}
                </p>
                <dl className="flex flex-col gap-2.5 self-stretch card p-4 text-left">
                    {facts.map(([label, value]) => (
                        <div key={label}>
                            <dt className="text-sm text-muted-foreground">
                                {label}
                            </dt>
                            <dd>{value}</dd>
                        </div>
                    ))}
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            Huella SHA-256
                        </dt>
                        <dd className="font-mono text-sm break-all">
                            {acta.hash}
                        </dd>
                    </div>
                </dl>
                <p className="text-sm text-muted-foreground">
                    Esta página no muestra el texto del documento, el trazo ni
                    el nombre completo.
                </p>
            </section>
        </PersonFrame>
    );
}

import PersonHeading from '@/components/humetria/person-heading';
import { Link } from '@inertiajs/react';
import { Check } from 'lucide-react';
import ToneTile from '@/components/humetria/tone-tile';
import { Button } from '@/components/ui/button';
import type { SignedActa } from '@/types';

/**
 * «Firmado» (board «Firma confirmada»): when, how and the folio of the acta, the way to see and print it, and back to where
 * the document came from.
 */
export default function SignedSummary({
    signed,
    lead,
    actaLabel,
    backLabel,
}: {
    signed: SignedActa;
    lead: string;
    actaLabel: string;
    backLabel: string;
}) {
    return (
        <section className="flex flex-col items-center gap-4 text-center">
            <ToneTile icon={Check} tone="ok" size="lg" />
            <PersonHeading title="Firmado">{lead}</PersonHeading>
            <dl className="flex flex-col gap-3 self-stretch card p-4 text-left">
                <div>
                    <dt className="text-sm text-muted-foreground">
                        Fecha y hora
                    </dt>
                    <dd>{signed.signedAt} (hora de México)</dd>
                </div>
                <div>
                    <dt className="text-sm text-muted-foreground">Método</dt>
                    <dd>{signed.method}</dd>
                </div>
                <div>
                    <dt className="text-sm text-muted-foreground">Folio</dt>
                    <dd className="tabular-nums">{signed.folio}</dd>
                </div>
            </dl>
            <div className="flex w-full flex-col gap-2">
                <Button asChild className="h-12 w-full text-base font-semibold">
                    <a href={signed.actaUrl} target="_blank" rel="noopener">
                        {actaLabel}
                    </a>
                </Button>
                <Button
                    asChild
                    variant="outline"
                    className="h-12 w-full text-base"
                >
                    <Link href={signed.returnUrl}>{backLabel}</Link>
                </Button>
            </div>
        </section>
    );
}

import { Badge } from '@/components/ui/badge';
import type { CompanyLegalData } from '@/types';

/** The legal name, RFC and trade name of the company, read only: Humetría keeps them as its tax certificate says. */
export default function LegalIdentityCard({
    legal,
}: {
    legal: CompanyLegalData;
}) {
    return (
        <section
            aria-labelledby="legal-identity"
            className="flex flex-col gap-4 card p-6"
        >
            <div className="flex flex-wrap items-baseline justify-between gap-4">
                <h2 id="legal-identity" className="text-card-title">
                    Razón social y RFC
                </h2>
                <Badge variant="secondary">Solo lectura</Badge>
            </div>
            <dl className="grid gap-x-4 gap-y-2 text-sm sm:grid-cols-[160px_minmax(0,1fr)]">
                <dt className="text-muted-foreground">Razón social</dt>
                <dd className="font-medium">{legal.legalName}</dd>
                <dt className="text-muted-foreground">RFC</dt>
                <dd className="font-mono font-medium">{legal.rfc}</dd>
                <dt className="text-muted-foreground">Nombre comercial</dt>
                <dd className="font-medium">{legal.tradeName}</dd>
            </dl>
            <p className="text-sm text-muted-foreground">
                Los registró Humetría al dar de alta tu empresa, con la
                constancia de situación fiscal. Si algo está mal, escríbenos y
                lo corregimos.
            </p>
        </section>
    );
}

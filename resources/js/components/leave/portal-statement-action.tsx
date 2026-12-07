import { Form } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import PortalSignLink from '@/components/humetria/portal-sign-link';
import { Button } from '@/components/ui/button';
import { acknowledge } from '@/routes/portal/vacations/statements';

/**
 * What the person does with their statement, under the sheet: with a key, «Leer y firmar» (spec «Firma por documento» §7);
 * without one, «Confirmo que recibí esta constancia» as a confirmation without a signature, and the invitation to sign. Once
 * received, when, and the acta when they signed it.
 */
export default function PortalStatementAction({
    slug,
    statementId,
    acknowledgedOn,
    hasKey,
    signUrl,
    actaUrl,
}: {
    slug: string;
    statementId: string;
    acknowledgedOn: string | null;
    hasKey: boolean;
    signUrl: string | null;
    actaUrl: string | null;
}) {
    if (acknowledgedOn !== null || signUrl === null) {
        return (
            <p className="flex flex-wrap items-center gap-2 text-base font-medium text-primary">
                <CircleCheck aria-hidden className="size-5" />
                {actaUrl === null ? 'Recibida' : 'Firmada'} el {acknowledgedOn}
                {actaUrl !== null && (
                    <a
                        href={actaUrl}
                        className="touch-hit rounded-sm underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        Ver mi acta
                    </a>
                )}
            </p>
        );
    }

    if (hasKey) {
        return <PortalSignLink signUrl={signUrl} primary />;
    }

    return (
        <div className="flex flex-col gap-2.5">
            <Form
                {...acknowledge.form({ tenant: slug, statement: statementId })}
            >
                {({ processing }) => (
                    <Button
                        type="submit"
                        size="lg"
                        className="w-full"
                        disabled={processing}
                    >
                        Confirmo que recibí esta constancia
                    </Button>
                )}
            </Form>
            <PortalSignLink signUrl={signUrl} primary={false} />
        </div>
    );
}

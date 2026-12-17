import { Form } from '@inertiajs/react';
import InputError from '@/components/humetria/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { curpReadingView } from '@/lib/hiring/document-curp';
import { curp as useCurp } from '@/routes/tenant/onboarding/documents';
import type { CurpReading } from '@/types';

/**
 * Under the «CURP» document: the CURP its PDF carries next to the one on file (Disposición Cuarta, fr. III), and the
 * button that saves it as the person's. Nothing changes on its own. Masked in recordings: it is the person's CURP.
 */
export default function DocumentCurpReading({
    reading,
    person,
}: {
    reading: CurpReading;
    person: string;
}) {
    const tenantSlug = useTenantSlug();
    const view = curpReadingView(reading, person);

    return (
        <div
            data-test="curp-reading"
            className="flex flex-col gap-2.5 rounded-lg border p-4"
        >
            <div className="flex flex-wrap items-center gap-2">
                <span className="font-medium">{view.title}</span>
                <Badge variant={view.badge.variant}>{view.badge.label}</Badge>
            </div>
            {view.curp !== null && (
                <span className="ph-mask font-mono text-lg tracking-wide break-all">
                    {view.curp}
                </span>
            )}
            <span className="ph-mask text-sm text-muted-foreground">
                {view.text}
            </span>
            {view.action !== null && (
                <Form
                    {...useCurp.form({
                        tenant: tenantSlug,
                        document: reading.documentId,
                    })}
                    // The window stays open on the result: «Coincide con la registrada».
                    options={{ preserveScroll: true, preserveState: true }}
                >
                    {({ processing, errors }) => (
                        <>
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                loading={processing}
                            >
                                {view.action}
                            </Button>
                            <InputError message={errors['curp']} />
                        </>
                    )}
                </Form>
            )}
        </div>
    );
}

import { FileSignature, UserRound } from 'lucide-react';
import PageHeader from '@/components/humetria/page-header';
import RequestLinkButton from '@/components/seating/request-link-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { resend } from '@/routes/tenant/seating/acknowledgments';
import type { AssessmentRecord } from '@/types';

/**
 * The person assessed, the state of the assessment and their position; once signed, the acta the Comisión signed with its key
 * and the link to send the person again.
 */
export default function AssessmentHeader({
    person,
    position,
    assessment,
    canResend,
}: {
    person: string;
    position: string;
    assessment: AssessmentRecord & { actaUrl: string | null };
    canResend: boolean;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <PageHeader
            title={person}
            status={
                <Badge
                    variant={
                        assessment.status === 'signed' ? 'secondary' : 'outline'
                    }
                >
                    {assessment.statusLabel}
                </Badge>
            }
            facts={[{ icon: UserRound, text: position }]}
        >
            {assessment.actaUrl !== null && (
                <Button variant="outline" asChild>
                    <a href={assessment.actaUrl}>
                        <FileSignature aria-hidden />
                        Ver el acta de firma
                    </a>
                </Button>
            )}
            {canResend && (
                <RequestLinkButton
                    form={resend.form([tenantSlug, assessment.id])}
                    label="Reenviar enlace a la persona"
                />
            )}
        </PageHeader>
    );
}

import FormSheet from '@/components/humetria/form-sheet';
import Notice from '@/components/humetria/notice';
import RejectSignupRequestButton from '@/components/organization/reject-signup-request-button';
import SignupApprovalFields from '@/components/organization/signup-approval-fields';
import SignupRequestFacts from '@/components/organization/signup-request-facts';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { noticeText, sentPhrase } from '@/lib/organization/signup-requests';
import { options as areaOptions } from '@/routes/tenant/areas';
import { approve } from '@/routes/tenant/employees/signup-requests';
import { options as managerOptions } from '@/routes/tenant/org-chart/people';
import type { ChoiceOption, SignupRequestRow } from '@/types';

/** The errors of the request as a whole, not of a field: its center, its email, the seats of the plan. */
const WHOLE = ['request', 'email', 'seats'];

/**
 * «Revisar a …» (pantalla Aprobar): what the person sent, what RH completes so they are like anyone in Empleados, and
 * the two ways out. Approving adds them and sends their invitation; rejecting tells them nothing.
 */
export default function ReviewSignupRequestSheet({
    request,
    genders,
    onOpenChange,
}: {
    request: SignupRequestRow;
    genders: ChoiceOption[];
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();
    // What RH completes on approving is what Empleados asks: the same searches, and only these.
    const choices = {
        areasUrl: areaOptions.url(tenantSlug),
        managersUrl: managerOptions.url(tenantSlug),
        genders,
    };
    const notice = noticeText(request.notice);

    return (
        <FormSheet
            open
            onOpenChange={onOpenChange}
            title={`Revisar a ${request.name}`}
            description={`Se registró ${sentPhrase(request.sent_at)} con el enlace de ${request.work_center}.`}
            form={approve.form({
                tenant: tenantSlug,
                signupRequest: request.id,
            })}
            submit="Aprobar e invitar"
            secondary={
                <RejectSignupRequestButton
                    requestId={request.id}
                    onOpenChange={onOpenChange}
                />
            }
        >
            {(errors) => (
                <div className="flex flex-col gap-6">
                    {WHOLE.map(
                        (key) =>
                            errors[key] !== undefined && (
                                <Notice
                                    key={key}
                                    data-test="signup-review-error"
                                >
                                    {errors[key]}
                                </Notice>
                            ),
                    )}
                    {notice !== null && (
                        <Notice>
                            <strong>{notice}.</strong> Si es la misma persona,
                            rechaza esta solicitud.
                        </Notice>
                    )}
                    <SignupRequestFacts request={request} />
                    <SignupApprovalFields
                        request={request}
                        choices={choices}
                        errors={errors}
                    />
                    <p className="text-caption text-muted-foreground">
                        Si la rechazas, no le avisamos.
                    </p>
                </div>
            )}
        </FormSheet>
    );
}

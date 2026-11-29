import { Link, router } from '@inertiajs/react';
import { Copy, Lock, Tag, User, Users } from 'lucide-react';
import PageHeader from '@/components/humetria/page-header';
import RowMenu from '@/components/humetria/row-menu';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { openApplicationsLabel, sharedFact } from '@/lib/surveys/detail-text';
import { builder, duplicate } from '@/routes/tenant/surveys';
import { create } from '@/routes/tenant/surveys/applications';
import type { PageFact, SurveyDetail } from '@/types';

/** The top of a survey: its mode, its fields and who it is shared with; what whoever manages it can do. */
export default function SurveyDetailHeader({
    survey,
    latestVersionId,
    open,
    shared,
    canManage,
    onShare,
}: {
    survey: SurveyDetail;
    latestVersionId: string | null;
    open: number;
    shared: number;
    canManage: boolean;
    onShare: () => void;
}) {
    const tenantSlug = useTenantSlug();
    const openLabel = openApplicationsLabel(open);
    const anonymous = survey.mode === 'anonymous';
    const facts: PageFact[] = [
        anonymous
            ? { icon: Lock, text: 'Anónima: no se guarda nombre ni hora' }
            : {
                  icon: User,
                  text: 'Identificada: cada respuesta lleva su nombre',
              },
        ...(survey.fields.length > 0
            ? [{ icon: Tag, text: `Campos: ${survey.fields.join(', ')}` }]
            : []),
        { icon: Users, text: sharedFact(shared) },
    ];

    return (
        <PageHeader
            caption={anonymous ? 'Encuesta anónima' : 'Encuesta identificada'}
            title={survey.name}
            status={
                openLabel === null ? undefined : (
                    <Badge variant="success">{openLabel}</Badge>
                )
            }
            facts={facts}
        >
            {canManage && (
                <Button variant="outline" onClick={onShare}>
                    Compartir
                </Button>
            )}
            {latestVersionId !== null && (
                <Button variant="outline" asChild>
                    <Link
                        href={builder.url([
                            tenantSlug,
                            survey.id,
                            latestVersionId,
                        ])}
                    >
                        Ver preguntas
                    </Link>
                </Button>
            )}
            {canManage && latestVersionId !== null && (
                <Button asChild>
                    <Link href={create.url([tenantSlug, survey.id])}>
                        Nueva aplicación
                    </Link>
                </Button>
            )}
            {canManage && (
                <>
                    <RowMenu
                        label="Más acciones de la encuesta"
                        items={[
                            {
                                label: 'Duplicar encuesta',
                                icon: Copy,
                                onSelect: () =>
                                    router.post(
                                        duplicate.url([tenantSlug, survey.id]),
                                        {
                                            name: `Copia de ${survey.name}`.slice(
                                                0,
                                                120,
                                            ),
                                            mode: survey.mode,
                                        },
                                    ),
                            },
                        ]}
                    />
                </>
            )}
        </PageHeader>
    );
}
